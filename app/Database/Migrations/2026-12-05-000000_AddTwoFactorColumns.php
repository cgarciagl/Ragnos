<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Columnas de la verificación en dos pasos (TOTP) en gen_usuarios.
 *
 * Idempotente: los scripts base de Ragnos 2.0 ya traen las columnas y no
 * registran migraciones, así que "php spark migrate" sobre una base recién
 * instalada no debe fallar.
 */
class AddTwoFactorColumns extends Migration
{
    private const COLUMNS = [
        'usu_totp_secret'   => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
        'usu_totp_last'     => ['type' => 'BIGINT', 'null' => true],
        'usu_totp_recovery' => ['type' => 'TEXT', 'null' => true],
    ];

    public function up(): void
    {
        $missing = array_filter(
            self::COLUMNS,
            fn (string $name) => ! $this->db->fieldExists($name, 'gen_usuarios'),
            ARRAY_FILTER_USE_KEY,
        );

        if ($missing !== []) {
            $this->forge->addColumn('gen_usuarios', $missing);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::COLUMNS) as $name) {
            if ($this->db->fieldExists($name, 'gen_usuarios')) {
                $this->forge->dropColumn('gen_usuarios', $name);
            }
        }
    }
}
