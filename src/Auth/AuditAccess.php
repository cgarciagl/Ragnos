<?php

declare(strict_types=1);

namespace Ragnos\Auth;

use Ragnos\Auth\Drivers\ShieldAuthDriver;
use Throwable;

/**
 * ¿Quién puede explorar la bitácora de auditoría (gen_audit_logs)?
 *
 * Solo los administradores: con la autenticación nativa, el grupo
 * Administrador (el mismo que ve el menú Administración); con
 * Shield, los grupos de RagnosConfig::$shieldAdminGroups. Se pregunta al
 * dibujar cada ficha, así que solo usa el usuario que la petición ya cargó
 * (el mismo que revisan los permisos): no agrega consultas.
 */
final class AuditAccess
{
    /** Respuesta fija para pruebas (null = la real). */
    private static ?bool $testAnswer = null;

    public static function fake(?bool $answer): void
    {
        self::$testAnswer = $answer;
    }

    public static function canExplore(): bool
    {
        if (self::$testAnswer !== null) {
            return self::$testAnswer;
        }

        try {
            $auth = service('Admin_aut');
            if (ShieldAuthDriver::isActive()) {
                foreach (PermissionStore::shieldAdminGroups() as $group) {
                    if ($auth->isUserInGroup($group)) {
                        return true;
                    }
                }

                return false;
            }

            return $auth->isUserInGroup('Administrador');
        } catch (Throwable) {
            return false;
        }
    }

    /** Enlace al explorador filtrado a un registro (no consulta nada). */
    public static function recordUrl(string $table, string $id): string
    {
        return site_url('auditoria') . '?' . http_build_query(['tabla' => $table, 'registro' => $id]);
    }
}
