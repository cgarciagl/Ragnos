<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tabla gen_filtros: los filtros que cada usuario guarda en la grilla de un
 * dataset (búsqueda, campo, orden y condiciones) para volver a aplicarlos.
 *
 * Idempotente: los scripts base ya traen la tabla y no registran migraciones.
 */
class AddSavedFiltersTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('gen_filtros', false)) {
            return;
        }

        $this->forge->addField([
            'fil_id'      => ['type' => 'INTEGER', 'auto_increment' => true],
            'fil_usuario' => ['type' => 'INTEGER'],
            'fil_dataset' => ['type' => 'VARCHAR', 'constraint' => 150],
            'fil_nombre'  => ['type' => 'VARCHAR', 'constraint' => 80],
            'fil_estado'  => ['type' => 'TEXT'],
            'fil_fecha'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('fil_id');
        $this->forge->addUniqueKey(['fil_usuario', 'fil_dataset', 'fil_nombre']);
        $this->forge->createTable('gen_filtros');
    }

    public function down(): void
    {
        $this->forge->dropTable('gen_filtros', true);
    }
}
