<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tabla gen_permisos: los permisos por grupo y acción que el administrador
 * edita desde Grupos de usuarios (complementan setPermissions()).
 *
 * Idempotente: los scripts base ya traen la tabla y no registran migraciones.
 */
class AddPermissionsTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('gen_permisos', false)) {
            return;
        }

        $this->forge->addField([
            'per_id'       => ['type' => 'INTEGER', 'auto_increment' => true],
            'per_grupo'    => ['type' => 'INTEGER'],
            'per_dataset'  => ['type' => 'VARCHAR', 'constraint' => 150],
            // Admite NULL: en Oracle '' es NULL, y una fila sin acciones ('')
            // es la que quita el acceso.
            'per_acciones' => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => '', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('per_id');
        $this->forge->addUniqueKey(['per_grupo', 'per_dataset']);
        $this->forge->createTable('gen_permisos');
    }

    public function down(): void
    {
        $this->forge->dropTable('gen_permisos', true);
    }
}
