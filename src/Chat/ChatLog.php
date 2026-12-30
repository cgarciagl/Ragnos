<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use CodeIgniter\Database\ConnectionInterface;

/**
 * Registro de uso del chat (gen_chat_log) y los límites que dependen de él:
 * preguntas por hora de cada usuario, tokens del mes y preguntas a la vez.
 *
 * La fila se aparta ANTES de llamar al modelo: así, muchas preguntas
 * simultáneas no pasan de más, y una que se corta a la mitad queda contada.
 */
final class ChatLog
{
    public const TABLE = 'gen_chat_log';

    public const RUNNING = 'curso';
    public const STATUSES = [self::RUNNING, 'ok', 'error', 'cancelada'];

    private ConnectionInterface $db;

    public function __construct(private ChatConfig $config, ?ConnectionInterface $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Revisa los límites y aparta la fila de la pregunta.
     *
     * @return int id de la fila
     *
     * @throws ChatException reason = limit_hour, limit_month, limit_user, limit_busy o limit_own
     */
    public function start(int $userId, string $question): int
    {
        return $this->locked(function () use ($userId, $question): int {
            $now  = time();
            $live = date('Y-m-d H:i:s', $now - $this->config->timeout() - 30);

            // Una pregunta a la vez por persona: cada una ocupa un proceso de PHP.
            $running = $this->db->table(self::TABLE)->select('cha_usuario')
                ->where('cha_estado', self::RUNNING)->where('cha_fecha >=', $live)->get()->getResultArray();
            if (in_array($userId, array_map('intval', array_column($running, 'cha_usuario')), true)) {
                throw new ChatException('limit_own');
            }
            if ($this->config->maxConcurrent() > 0 && count($running) >= $this->config->maxConcurrent()) {
                throw new ChatException('limit_busy');
            }

            $perHour = $this->config->questionsPerHour();
            if ($perHour > 0) {
                $asked = $this->db->table(self::TABLE)->where('cha_usuario', $userId)
                    ->where('cha_fecha >=', date('Y-m-d H:i:s', $now - 3600))->countAllResults();
                if ($asked >= $perHour) {
                    throw new ChatException('limit_hour');
                }
            }
            if ($this->config->monthlyTokens() > 0 && $this->monthTokens() >= $this->config->monthlyTokens()) {
                throw new ChatException('limit_month');
            }
            if ($this->config->userMonthlyTokens() > 0 && $this->monthTokens($userId) >= $this->config->userMonthlyTokens()) {
                throw new ChatException('limit_user');
            }

            $this->db->table(self::TABLE)->insert([
                'cha_usuario'  => $userId,
                'cha_fecha'    => date('Y-m-d H:i:s', $now),
                'cha_modelo'   => mb_substr($this->config->model(), 0, 100),
                'cha_pregunta' => $this->config->logQuestions() ? $question : null,
                'cha_entrada'  => 0,
                'cha_salida'   => 0,
                'cha_estado'   => self::RUNNING,
            ]);

            return (int) $this->db->insertID();
        });
    }

    /** Suma lo gastado hasta ahora: si el proceso muere, ya quedó contado. */
    public function progress(int $id, int $tokensIn, int $tokensOut): void
    {
        $this->db->table(self::TABLE)->where('cha_id', $id)->update(['cha_entrada' => $tokensIn, 'cha_salida' => $tokensOut]);
    }

    /** @param list<array{tool: string, args: array<mixed>|null, error: bool}> $queries */
    public function finish(int $id, string $status, array $queries, int $tokensIn, int $tokensOut): void
    {
        if (!$this->config->logQuestions()) {
            $queries = array_map(static fn (array $query): array => ['args' => self::withoutValues($query['args'] ?? [])] + $query, $queries);
        }
        $this->db->table(self::TABLE)->where('cha_id', $id)->update([
            'cha_estado'    => $status,
            'cha_entrada'   => $tokensIn,
            'cha_salida'    => $tokensOut,
            'cha_consultas' => $queries === [] ? null : json_encode($queries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }

    /** @param int|null $userId null = de todo el sistema */
    public function monthTokens(?int $userId = null): int
    {
        $query = $this->db->table(self::TABLE)
            ->select('SUM(cha_entrada) AS entrada, SUM(cha_salida) AS salida', false)
            ->where('cha_fecha >=', date('Y-m-01 00:00:00'));
        if ($userId !== null) {
            $query->where('cha_usuario', $userId);
        }
        $row = $query->get()->getRowArray() ?? [];

        return (int) array_sum(array_map('intval', $row));
    }

    /** @return array{questions: int, in: int, out: int, users: int} */
    public function monthUsage(): array
    {
        $row = array_change_key_case($this->db->table(self::TABLE)
            ->select('COUNT(*) AS preguntas, COUNT(DISTINCT cha_usuario) AS usuarios, SUM(cha_entrada) AS entrada, SUM(cha_salida) AS salida', false)
            ->where('cha_fecha >=', date('Y-m-01 00:00:00'))
            ->get()->getRowArray() ?? []);

        return [
            'questions' => (int) ($row['preguntas'] ?? 0),
            'in'        => (int) ($row['entrada'] ?? 0),
            'out'       => (int) ($row['salida'] ?? 0),
            'users'     => (int) ($row['usuarios'] ?? 0),
        ];
    }

    /** Qué se consultó, sin los textos y valores que delatan la pregunta. */
    private static function withoutValues(array $args): array
    {
        unset($args['query'], $args['id'], $args['master']);
        foreach (is_array($args['filters'] ?? null) ? $args['filters'] : [] as $i => $filter) {
            if (is_array($filter)) {
                unset($args['filters'][$i]['value']);
            }
        }

        return $args;
    }

    /**
     * Contar y apartar son dos pasos: el candado evita que dos preguntas
     * simultáneas lean el mismo total. Vale para un servidor; con varios, a lo
     * sumo se cuela una por servidor.
     *
     * @param callable(): int $work
     */
    private function locked(callable $work): int
    {
        $handle = @fopen(WRITEPATH . 'cache/ragnos_chat.lock', 'c');
        if ($handle !== false) {
            flock($handle, LOCK_EX);
        }
        try {
            return $work();
        } finally {
            if ($handle !== false) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }
}
