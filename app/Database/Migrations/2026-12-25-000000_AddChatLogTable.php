<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tabla gen_chat_log: una fila por pregunta al chat con IA (quién, cuándo, qué
 * datasets consultó y cuántos tokens gastó). De ella salen los límites de uso.
 *
 * Idempotente: los scripts base ya traen la tabla y no registran migraciones.
 */
class AddChatLogTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('gen_chat_log', false)) {
            return;
        }

        $this->forge->addField([
            'cha_id'        => ['type' => 'INTEGER', 'auto_increment' => true],
            'cha_usuario'   => ['type' => 'INTEGER'],
            'cha_fecha'     => ['type' => 'DATETIME'],
            'cha_modelo'    => ['type' => 'VARCHAR', 'constraint' => 100],
            'cha_pregunta'  => ['type' => 'TEXT', 'null' => true],
            'cha_consultas' => ['type' => 'TEXT', 'null' => true],
            'cha_entrada'   => ['type' => 'INTEGER', 'default' => 0],
            'cha_salida'    => ['type' => 'INTEGER', 'default' => 0],
            'cha_estado'    => ['type' => 'VARCHAR', 'constraint' => 20],
        ]);
        $this->forge->addPrimaryKey('cha_id');
        $this->forge->addKey('cha_fecha');
        $this->forge->createTable('gen_chat_log');
    }

    public function down(): void
    {
        $this->forge->dropTable('gen_chat_log', true);
    }
}
