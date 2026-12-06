<?php

declare(strict_types=1);

namespace Ragnos\Auth;

use CodeIgniter\Database\ConnectionInterface;
use Throwable;

/**
 * Permisos por grupo y acción que el administrador edita desde Grupos de
 * usuarios (tabla gen_permisos). Complementan setPermissions():
 *
 * - Solo aplican a datasets que llaman a setPermissions() (la matriz del código
 *   es el punto de partida).
 * - Una fila (grupo, dataset) reemplaza lo que el código decía para ese grupo,
 *   o se lo da si el código no lo mencionaba. Sin fila, manda el código.
 * - Para los usuarios de un grupo con fila, la entrada '*' del código tampoco
 *   cuenta (RDataset::setPermissions): la fila es todo lo que tienen.
 * - El grupo 1 (administradores) no se edita: así nadie se queda fuera.
 */
final class PermissionStore
{
    public const TABLE = 'gen_permisos';

    /** grupo 1: siempre con los permisos del código */
    public const PROTECTED_GROUP = 1;

    /** @var array<string, bool> disponibilidad por conexión */
    private static array $available = [];

    public function __construct(private ?ConnectionInterface $db = null)
    {
        $this->db ??= db_connect();
    }

    /** ¿Existe la tabla? (si no, todo sigue como antes; php spark migrate la crea) */
    public function isAvailable(): bool
    {
        // Los grupos de gen_permisos son los de Ragnos: con Shield, sus grupos
        // y permisos se administran en Shield.
        if (Drivers\ShieldAuthDriver::isActive()) {
            return false;
        }
        $key = spl_object_hash($this->db);
        if (! isset(self::$available[$key])) {
            try {
                self::$available[$key] = $this->db->tableExists(self::TABLE, false);
            } catch (Throwable) {
                self::$available[$key] = false;
            }
        }

        return self::$available[$key];
    }

    /** Olvida la disponibilidad guardada (pruebas, migraciones). */
    public static function reset(): void
    {
        self::$available = [];
    }

    /** Nombre con el que se guarda un dataset: la clase sin App\Controllers\. */
    public static function datasetKey(string $class): string
    {
        $class = ltrim($class, '\\');

        return str_starts_with($class, 'App\\Controllers\\') ? substr($class, strlen('App\\Controllers\\')) : $class;
    }

    /**
     * La matriz del código con las filas de la tabla aplicadas.
     *
     * @param array<string, string|list<string>> $permissions grupo => acciones
     * @param array<string, string>|null         $rows        filas ya leídas con rowsFor()
     *
     * @return array<string, string|list<string>>
     */
    public function apply(string $dataset, array $permissions, ?array $rows = null): array
    {
        foreach ($rows ?? $this->rowsFor($dataset) as $group => $actions) {
            foreach (array_keys($permissions) as $key) {
                if ($key !== '*' && mb_strtoupper((string) $key) === mb_strtoupper($group)) {
                    unset($permissions[$key]);
                }
            }
            $permissions[$group] = $actions;
        }

        return $permissions;
    }

    /**
     * Filas de un dataset: nombre del grupo => acciones (texto separado por comas).
     *
     * @return array<string, string>
     */
    public function rowsFor(string $dataset): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $rows = $this->db->table(self::TABLE . ' p')
            ->select('g.gru_nombre, p.per_acciones')
            ->join('gen_gruposdeusuarios g', 'g.gru_id = p.per_grupo')
            ->where('p.per_dataset', $dataset)
            ->where('p.per_grupo !=', self::PROTECTED_GROUP)
            ->get()->getResultArray();

        return array_column($rows, 'per_acciones', 'gru_nombre');
    }

    /**
     * Acciones guardadas para un grupo: dataset => lista de acciones.
     *
     * @return array<string, list<string>>
     */
    public function forGroup(int $groupId): array
    {
        if (! $this->isAvailable()) {
            return [];
        }
        $rows = $this->db->table(self::TABLE)->where('per_grupo', $groupId)->get()->getResultArray();
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['per_dataset']] = array_values(array_filter(explode(',', (string) $row['per_acciones'])));
        }

        return $result;
    }

    /**
     * Guarda las acciones de un grupo en un dataset; null borra la fila (vuelve al código).
     *
     * @param list<string>|null $actions
     */
    public function save(int $groupId, string $dataset, ?array $actions): void
    {
        if ($groupId === self::PROTECTED_GROUP) {
            throw new \InvalidArgumentException('El grupo de administradores usa siempre los permisos del código.');
        }
        $table = $this->db->table(self::TABLE);
        $table->where('per_grupo', $groupId)->where('per_dataset', $dataset)->delete();
        if ($actions === null) {
            return;
        }
        $valid = array_values(array_intersect(\Ragnos\Controllers\RDataset::PERMISSION_ACTIONS, $actions));
        $this->db->table(self::TABLE)->insert([
            'per_grupo'    => $groupId,
            'per_dataset'  => $dataset,
            'per_acciones' => implode(',', $valid),
        ]);
    }

    /**
     * Datasets de app/Controllers que llaman a setPermissions(): los que se
     * pueden editar desde la administración de grupos.
     *
     * @return list<string>
     */
    public static function editableDatasets(?string $root = null): array
    {
        $root ??= APPPATH . 'Controllers';
        $result = [];
        if (! is_dir($root)) {
            return [];
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (! str_contains($code, '->setPermissions(') || ! preg_match('/^namespace\s+([^;]+);/m', $code, $ns)
                || ! preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $code, $cls)) {
                continue;
            }
            $result[] = self::datasetKey(trim($ns[1]) . '\\' . $cls[1]);
        }
        sort($result);

        return $result;
    }
}
