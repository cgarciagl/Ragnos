<?php

namespace App\Controllers\MuchosUsuarios {

    use Ragnos\Controllers\RDatasetController;

    final class Pedidos extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('mu_pedidos');
            $this->setIdField('id');
            $this->addField('cliente', ['label' => 'Cliente']);
            $this->setDetailsController('MuchosUsuarios\Renglones');
        }
    }

    final class Renglones extends RDatasetController
    {
        /** @var (callable(): void)|null */
        public static $enElHook = null;
        /** @var (callable(): void)|null lo que otra persona guarda cuando esta ya abrió su transacción */
        public static $antesDelBloqueo = null;

        public function __construct()
        {
            parent::__construct();
            $this->setTableName('mu_renglones');
            $this->setIdField('id');
            $this->addField('pedido', ['label' => 'Pedido', 'type' => 'hidden', 'default' => $this->master]);
            $this->addField('texto', ['label' => 'Texto']);
        }

        public function _filters()
        {
            $this->modelo->builder()->where('pedido', $this->master);
        }

        public function _masterSource(): ?array
        {
            if (self::$antesDelBloqueo !== null) {
                (self::$antesDelBloqueo)();
            }

            return parent::_masterSource();
        }

        public function _beforeInsert(&$data)
        {
            if (self::$enElHook !== null) {
                (self::$enElHook)();
            }
        }
    }

    /** El hook calcula el siguiente folio, como en la demo y en la documentación. */
    final class Folios extends RDatasetController
    {
        public static int $llamadas = 0;
        /** @var (callable(int): void)|null la otra persona, que guarda entre el MAX y el INSERT */
        public static $otraPersona = null;

        public function __construct()
        {
            parent::__construct();
            $this->setTableName('mu_folios');
            $this->setIdField('folio');
            $this->setAutoIncrement(false);
            $this->addField('texto', ['label' => 'Texto']);
        }

        public function _beforeInsert(&$data)
        {
            self::$llamadas++;
            if (empty($data['folio'])) {
                $max           = $this->modelo->db->table('mu_folios')->selectMax('folio', 'maximo')->get()->getRowArray();
                $data['folio'] = (int) ($max['maximo'] ?? 0) + 1;
                if (self::$otraPersona !== null) {
                    (self::$otraPersona)($data['folio']);
                }
            }
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\MuchosUsuarios\Folios;
    use App\Controllers\MuchosUsuarios\Renglones;
    use CodeIgniter\Config\Services;
    use Ragnos\Cache\ResultCache;
    use Ragnos\Controllers\RDatasetController;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Varias personas guardando y consultando al mismo tiempo. Los choques
     * reales se midieron con 30 sesiones; aquí se provocan uno por uno.
     */
    final class ManyUsersTest extends RagnosTestCase
    {
        use RequestSimulator;

        private const TABLES = ['mu_renglones', 'mu_pedidos', 'mu_folios'];

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTables();
            $this->db->query('CREATE TABLE mu_pedidos (' . self::autoIncrementPk('id') . ', cliente VARCHAR(20))');
            $this->db->query('CREATE TABLE mu_renglones (' . self::autoIncrementPk('id') . ', pedido INTEGER, texto VARCHAR(50))');
            $this->db->query('CREATE TABLE mu_folios (folio INTEGER NOT NULL PRIMARY KEY, texto VARCHAR(50))');
            $this->db->table('mu_pedidos')->insert(['cliente' => 'Ana']);
            $this->db->table('mu_folios')->insert(['folio' => 7, 'texto' => 'primero']);
            RDatasetController::useMastersMap(['muchosusuarios\renglones' => ['MuchosUsuarios\Pedidos']]);
            Folios::$llamadas    = 0;
            Folios::$otraPersona = null;
            Renglones::$enElHook = null;
            Renglones::$antesDelBloqueo = null;
        }

        protected function tearDown(): void
        {
            RDatasetController::useMastersMap(null);
            $this->dropTables();
            cache()->delete('mu_prueba');
            cache()->delete('mu_interna');
            Services::reset(true);
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (self::TABLES as $table) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
            }
        }

        private function nuevoFolio(array $post): Folios
        {
            $this->setPost($post + ['Ragnos_action' => 'insert']);
            $dataset = new Folios();
            $dataset->setEnableAudit(false);
            $dataset->modelo->processFormInput();

            return $dataset;
        }

        public function testUnFolioQueYaTomoOtraPersonaSeCalculaDeNuevo(): void
        {
            // La primera vez el hook da un folio ocupado (lo que ve quien leyó
            // el MAX justo antes de que otra persona guardara el suyo).
            Folios::$otraPersona = function (int $folio): void {
                if (Folios::$llamadas === 1) {
                    $this->db->table('mu_folios')->where('folio', 7)->update(['folio' => $folio]);
                }
            };
            $dataset = $this->nuevoFolio(['texto' => 'nuevo']);

            // Al deshacer el primer intento, el 8 vuelve a quedar libre pero el
            // hook repite el mismo valor; el segundo intento ya lo puede usar.
            $this->assertSame([], $dataset->modelo->errors);
            $this->assertSame(2, Folios::$llamadas);
            $this->assertSame(1, $this->db->table('mu_folios')->where('texto', 'nuevo')->countAllResults());
        }

        public function testUnRepetidoDelUsuarioNoSeReintenta(): void
        {
            $dataset = $this->nuevoFolio(['folio' => '7', 'texto' => 'repetido']);

            $this->assertSame(lang('Ragnos.Ragnos_db_unique'), $dataset->modelo->errors['general_error']);
            $this->assertSame(1, Folios::$llamadas);
            $this->assertSame(0, $this->db->table('mu_folios')->where('texto', 'repetido')->countAllResults());
        }

        public function testSiElHookInsisteEnElMismoRepetidoSeInforma(): void
        {
            Folios::$otraPersona = fn (int $folio) => $this->db->table('mu_folios')->insert(['folio' => $folio, 'texto' => 'otra']);
            $dataset             = $this->nuevoFolio(['texto' => 'nuevo']);

            $this->assertSame(lang('Ragnos.Ragnos_db_unique'), $dataset->modelo->errors['general_error']);
            $this->assertSame(2, Folios::$llamadas, 'Dos veces el mismo valor: no tiene caso seguir');
        }

        public function testDentroDeOtraTransaccionNoSeReintenta(): void
        {
            Folios::$otraPersona = fn (int $folio) => $this->db->table('mu_folios')->insert(['folio' => $folio, 'texto' => 'otra']);
            $this->db->transBegin();
            $this->nuevoFolio(['texto' => 'nuevo']);
            while ((int) $this->db->transDepth > 0 && $this->db->transRollback()) {
            }

            $this->assertSame(1, Folios::$llamadas);
        }

        public function testLosRenglonesDeUnMaestroEsperanSuTurno(): void
        {
            if (! in_array($this->db->DBDriver, ['MySQLi', 'Postgre'], true)) {
                $this->markTestSkipped('Solo MySQL/MariaDB y PostgreSQL bloquean la fila del maestro.');
            }
            $otra = $this->otraConexion();
            $libre  = fn (): bool => $this->puedeBloquear($otra);
            $enHook = null;
            Renglones::$enElHook = function () use (&$enHook, $libre): void {
                $enHook = $libre();
            };

            $this->assertTrue($libre());
            $this->setRequest(['Ragnos_master' => '1'], ['Ragnos_master' => '1']);
            $dataset = new Renglones();
            $dataset->setEnableAudit(false);
            $this->setPost(['Ragnos_master' => '1', 'Ragnos_action' => 'insert', 'pedido' => '1', 'texto' => 'uno']);
            $dataset->modelo->processFormInput();

            $this->assertSame([], $dataset->modelo->errors);
            $this->assertFalse($enHook, 'Mientras corre el hook, nadie más guarda en ese maestro');
            $this->assertTrue($libre(), 'Al terminar, el maestro queda libre');
            $otra->close();
        }

        private function otraConexion(): \CodeIgniter\Database\BaseConnection
        {
            $config = config('Database')->tests;
            if ($this->db->DBDriver === 'Postgre') {
                // pg_connect() reutiliza la conexión si los datos son idénticos.
                $config['DSN'] = "host={$config['hostname']} port={$config['port']} dbname={$config['database']} user={$config['username']} password='{$config['password']}' application_name=otra";
            }

            return \Config\Database::connect($config, false);
        }

        /**
         * En Firebird la transacción ve la base como estaba al empezar: si otra
         * persona guardó el maestro un instante después, hay que empezar otra.
         */
        public function testElHookVeLoQueOtraPersonaAcabaDeGuardarEnElMaestro(): void
        {
            if (! in_array($this->db->getPlatform(), ['MySQLi', 'Postgre', 'Firebird'], true)) {
                $this->markTestSkipped('Solo donde se bloquea la fila del maestro.');
            }
            $otra                       = $this->otraConexion();
            $veces                      = 0;
            Renglones::$antesDelBloqueo = function () use ($otra, &$veces): void {
                if ($veces++ === 0) {
                    $otra->table('mu_pedidos')->where('id', 1)->update(['cliente' => 'Eva']);
                }
            };
            $visto               = null;
            Renglones::$enElHook = function () use (&$visto): void {
                $visto = $this->db->table('mu_pedidos')->where('id', 1)->get()->getRowArray()['cliente'];
                // Escribir el maestro es lo que el motor rechazaba.
                $this->db->table('mu_pedidos')->where('id', 1)->update(['cliente' => 'Eva 2']);
            };

            $this->setRequest(['Ragnos_master' => '1'], ['Ragnos_master' => '1']);
            $dataset = new Renglones();
            $dataset->setEnableAudit(false);
            $this->setPost(['Ragnos_master' => '1', 'Ragnos_action' => 'insert', 'pedido' => '1', 'texto' => 'uno']);
            $dataset->modelo->processFormInput();
            $otra->close();

            $this->assertSame([], $dataset->modelo->errors);
            $this->assertSame('Eva', $visto);
            $this->assertSame('Eva 2', $this->db->table('mu_pedidos')->where('id', 1)->get()->getRowArray()['cliente']);
            $this->assertSame(1, $this->db->table('mu_renglones')->countAllResults());
        }

        /** ¿Otra conexión puede tomar el pedido 1 en este momento? */
        private function puedeBloquear($otra): bool
        {
            $otra->simpleQuery('BEGIN');
            try {
                $ok = $otra->simpleQuery('SELECT id FROM mu_pedidos WHERE id = 1 FOR UPDATE NOWAIT') !== false;
            } catch (\Throwable) {
                $ok = false;
            }
            $otra->simpleQuery('ROLLBACK');

            return $ok;
        }

        public function testElResultadoSeCalculaUnaVez(): void
        {
            $veces   = 0;
            $calcula = function () use (&$veces): array {
                $veces++;

                return ['total' => 5];
            };
            $this->assertSame(['total' => 5], ResultCache::remember('mu_prueba', 600, $calcula));
            $this->assertSame(['total' => 5], ResultCache::remember('mu_prueba', 600, $calcula));
            $this->assertSame(1, $veces);
            $this->assertSame(600, $this->vida('mu_prueba'));
            $this->assertSame([], glob(WRITEPATH . 'cache/ragnos_calc_*.lock'));
        }

        public function testUnResultadoCalculadoMientrasOtroGuardabaDuraPoco(): void
        {
            ResultCache::remember('mu_prueba', 86400, static function (): array {
                ResultCache::noteWrite(); // otra persona guardó a media consulta

                return ['total' => 5];
            });

            $this->assertSame(ResultCache::STALE_TTL, $this->vida('mu_prueba'));
        }

        public function testUnGuardadoDeRagnosCuentaComoEscritura(): void
        {
            ResultCache::remember('mu_prueba', 86400, function (): array {
                $this->nuevoFolio(['texto' => 'durante la consulta']);

                return ['total' => 5];
            });

            $this->assertSame(ResultCache::STALE_TTL, $this->vida('mu_prueba'));
        }

        public function testUnCalculoDentroDeOtroNoSeEsperaASiMismo(): void
        {
            $inicio = microtime(true);
            $valor  = ResultCache::remember('mu_prueba', 60, static fn () => ResultCache::remember('mu_interna', 60, static fn () => 3) + 1);

            $this->assertSame(4, $valor);
            $this->assertLessThan(5, microtime(true) - $inicio);
        }

        private function vida(string $clave): int
        {
            $datos = cache()->getMetaData($clave);

            return (int) round($datos['expire'] - $datos['mtime']);
        }
    }
}
