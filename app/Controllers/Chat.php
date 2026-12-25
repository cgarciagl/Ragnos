<?php

namespace App\Controllers;

use Ragnos\Chat\ChatController;

/**
 * Chat con IA integrado (solo consulta). Se enciende y se configura en
 * RagnosConfig ($chatEnabled y las demás propiedades $chat*).
 */
class Chat extends ChatController
{
    /** POST chat/preguntar: question y history (JSON con {q, a}). */
    public function preguntar()
    {
        return $this->ask();
    }
}
