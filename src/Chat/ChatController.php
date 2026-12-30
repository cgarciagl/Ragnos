<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use CodeIgniter\HTTP\ResponseInterface;
use Ragnos\Controllers\BaseController;
use Ragnos\Filters\RagnosCsrf;
use Throwable;

/**
 * Recibe la pregunta del panel del chat y contesta con una línea de JSON por
 * suceso (NDJSON): los pasos conforme ocurren y, al final, la respuesta.
 *
 * Solo para la sesión del navegador, con su token CSRF: un token de la API no
 * sirve aquí, porque la petición Bearer no pasa por el filtro CSRF.
 */
abstract class ChatController extends BaseController
{
    /** Segundos entre señales de vida; también es lo que tarda en notar que la persona cerró. */
    private const HEARTBEAT = 2.0;

    private float $lastBeat = 0.0;

    protected function ask(): ResponseInterface
    {
        $config = new ChatConfig();
        if (!$config->enabled()) {
            return $this->fail(404, lang('Chat.error_forbidden'));
        }
        if (!$this->request->is('post') || RagnosCsrf::hasBearerToken($this->request) || isApiCall()) {
            return $this->fail(405, lang('Chat.error_forbidden'));
        }
        // Sin redirigir al login: la pantalla necesita saber que la sesión terminó.
        $auth = service('Admin_aut');
        if (!$auth->checkLogin()) {
            return $this->fail(401, lang('Chat.session'));
        }
        $this->checkLogin(); // y la verificación en dos pasos, si a esta persona le falta activarla
        if (!$config->allows($auth)) {
            return $this->fail(403, lang('Chat.error_forbidden'));
        }
        $entries  = ChatAccess::registered();
        $problems = $config->problems($entries);
        if ($problems !== []) {
            log_message('error', '[Chat] Configuración incompleta: ' . implode(', ', $problems));

            return $this->fail(503, lang('Chat.error_internal'));
        }

        $question = $this->request->getPost('question');
        $question = is_string($question) ? trim($question) : '';
        if ($question === '' || mb_strlen($question) > ChatSession::MAX_QUESTION) {
            return $this->fail(422, lang('Chat.error_question', [ChatSession::MAX_QUESTION]));
        }
        $history = self::history($this->request->getPost('history'));

        // La respuesta tarda: las demás pestañas de esta persona siguen funcionando.
        releaseSession();
        ignore_user_abort(true);
        @set_time_limit($config->timeout() + 60);
        $this->openStream();

        try {
            $answer = $this->runner($config, $entries, new SessionIdentity($auth))->run(
                $question,
                $history,
                fn (string $title) => $this->emit(['type' => 'step', 'text' => lang('Chat.step', [$title])]),
                $this->keepGoing(...),
            );
            $this->emit([
                'type'    => 'answer',
                'text'    => $answer->text,
                'sources' => array_map(static fn (array $source): array => ['title' => $source['title'], 'url' => site_url(ltrim($source['path'], '/'))], $answer->sources),
                'data'    => array_map(static fn (ChatEvidence $item): array => [
                    'title'   => $item->title,
                    'url'     => site_url(ltrim($item->path, '/')),
                    'summary' => $item->summary,
                    'columns' => $item->columns,
                    'rows'    => $item->rows,
                    'more'    => $item->empty ? lang('Chat.ev_none') : ($item->hidden > 0 ? lang('Chat.ev_more', [number_format($item->hidden)]) : ''),
                    'empty'   => $item->empty,
                ], $answer->evidence),
                'notes'   => $answer->notes,
                'context' => $answer->forModel(),
            ]);
        } catch (ChatException $e) {
            $this->emit(['type' => 'error', 'text' => lang("Chat.error_{$e->reason}")]);
        } catch (Throwable $e) {
            log_message('error', '[Chat] ' . $e::class . ': ' . $e->getMessage());
            $this->emit(['type' => 'error', 'text' => lang('Chat.error_internal')]);
        }

        return $this->response;
    }

    /** @param list<array<string, mixed>> $entries */
    protected function runner(ChatConfig $config, array $entries, SessionIdentity $user): ChatRunner
    {
        return new ChatRunner($config, $entries, $user);
    }

    /**
     * La conversación anterior la guarda el navegador: solo se aceptan textos,
     * pocos y cortos. Alterarla no da acceso a nada; los permisos no dependen
     * de lo que el modelo crea.
     *
     * @return list<array{q: string, a: string}>
     */
    private static function history(mixed $json): array
    {
        $list   = is_string($json) && strlen($json) < 200_000 ? json_decode($json, true) : null;
        $result = [];
        foreach (array_slice(is_array($list) ? array_values($list) : [], -ChatSession::MAX_HISTORY) as $turn) {
            if (is_array($turn) && is_string($turn['q'] ?? null) && is_string($turn['a'] ?? null) && trim($turn['q']) !== '' && trim($turn['a']) !== '') {
                $result[] = ['q' => $turn['q'], 'a' => $turn['a']];
            }
        }

        return $result;
    }

    private function fail(int $status, string $message): ResponseInterface
    {
        return $this->response->setStatusCode($status)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON(['type' => 'error', 'text' => $message]);
    }

    /** Desde aquí la respuesta sale conforme se escribe, sin esperar al final. */
    protected function openStream(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $this->response->setStatusCode(200)
            ->setHeader('Content-Type', 'application/x-ndjson; charset=UTF-8')
            ->setHeader('Cache-Control', 'no-store, no-transform')
            ->setHeader('X-Accel-Buffering', 'no') // nginx: sin juntar la respuesta
            ->setBody('')
            ->send(); // con las cookies: al terminar ya no se podrían mandar
        ob_start(); // CodeIgniter espera tener un búfer abierto
        $this->write("\n");
    }

    /** @param array<string, mixed> $event */
    protected function emit(array $event): void
    {
        $this->write(json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
    }

    protected function write(string $line): void
    {
        $this->lastBeat = microtime(true);
        echo $line;
        while (ob_get_level() > 1) {
            ob_end_flush();
        }
        if (ob_get_level() === 1) {
            ob_flush();
        }
        flush();
    }

    /** ¿Sigue ahí la persona? PHP solo lo nota al escribir, así que cada poco manda una línea vacía. */
    private function keepGoing(): bool
    {
        if (microtime(true) - $this->lastBeat >= self::HEARTBEAT) {
            $this->write("\n");
        }

        return connection_aborted() === 0;
    }
}
