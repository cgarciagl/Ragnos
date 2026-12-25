<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use Ragnos\Mcp\McpIdentity;
use Throwable;

/**
 * Una pregunta de principio a fin, desde la web o la terminal: límites,
 * respuesta y registro de lo que se consultó y se gastó, termine como termine.
 */
final class ChatRunner
{
    private ChatLog $log;

    /** @param list<array<string, mixed>> $entries datasets registrados (ver ChatAccess::registered()) */
    public function __construct(private ChatConfig $config, private array $entries, private McpIdentity $user, private ?ChatProvider $provider = null, ?ChatLog $log = null)
    {
        $this->log = $log ?? new ChatLog($config);
    }

    /**
     * @param list<array{q: string, a: string}> $history
     * @param (callable(string): void)|null     $onStep
     * @param (callable(): bool)|null           $keepGoing
     *
     * @throws ChatException con el motivo para la persona; el detalle ya quedó en la bitácora
     */
    public function run(string $question, array $history = [], ?callable $onStep = null, ?callable $keepGoing = null): ChatAnswer
    {
        $id      = null;
        $session = null;
        $spent   = [0, 0];
        $status  = 'error';
        try {
            $id      = $this->log->start((int) $this->user->getUserId(), $question);
            $session = new ChatSession($this->config, $this->provider ?? ChatAccess::provider($this->config), $this->config->datasets($this->entries), $this->user);
            $answer  = $session->ask($question, $history, $onStep, function (int $in, int $out) use (&$spent, $id): void {
                $spent = [$in, $out];
                $this->log->progress((int) $id, $in, $out);
            }, $keepGoing);
            $status = 'ok';

            return $answer;
        } catch (ChatException $e) {
            if ($e->reason === 'cancelled') {
                $status = 'cancelada';
            } elseif (!str_starts_with($e->reason, 'limit_')) {
                log_message('error', "[Chat] {$e->reason}: " . $e->getMessage());
            }
            throw $e;
        } catch (Throwable $e) {
            log_message('error', '[Chat] ' . $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            throw new ChatException('internal', $e->getMessage());
        } finally {
            if ($id !== null) {
                try {
                    $this->log->finish($id, $status, $session?->queries() ?? [], ...$spent);
                } catch (Throwable $e) {
                    log_message('error', '[Chat] No se pudo cerrar el registro: ' . $e->getMessage());
                }
            }
        }
    }
}
