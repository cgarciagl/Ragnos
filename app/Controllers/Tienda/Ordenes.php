<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Ordenes extends RDatasetController
{
    public const STATUSES = [
        'Shipped'    => 'Enviado',
        'Resolved'   => 'Resuelto',
        'Cancelled'  => 'Cancelado',
        'On Hold'    => 'En espera',
        'Disputed'   => 'Disputado',
        'In Process' => 'En proceso'
    ];

    function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle('Ordenes de compra');
        $this->setTableName('orders');
        $this->setIdField('orderNumber');
        $this->setAutoIncrement(false);

        $this->addField('orderNumber', ['label' => 'Número de orden', 'rules' => 'required|is_unique']);
        $this->addField('orderDate', ['label' => 'Fecha de orden', 'rules' => 'required', 'type' => 'date']);
        // requiredDate es NOT NULL en la tabla: sin 'required', MySQL guardaba una
        // fecha cero y PostgreSQL rechazaba el alta.
        $this->addField('requiredDate', ['label' => 'Fecha requerida', 'rules' => 'required', 'type' => 'date']);
        $this->addField('shippedDate', ['label' => 'Fecha de envío', 'rules' => '', 'type' => 'date']);

        $this->addField('status', [
            'label'   => 'Estado',
            'rules'   => 'required',
            'type'    => 'dropdown',
            'default' => 'In Process',
            'options' => self::STATUSES
        ]);

        $this->addField('customerNumber', ['label' => 'Cliente', 'rules' => 'required']);
        $this->addSearch('customerNumber', 'Tienda\Clientes');

        $this->addField('comments', ['label' => 'Comentarios', 'type' => 'textarea']);

        $this->addField(
            'total',
            [
                'label' => 'Total',
                'rules' => 'disabled|money',
                'query' => 'select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`',
            ]
        );

        $this->setTableFields(['orderNumber', 'orderDate', 'status', 'customerNumber', 'total']);

        $this->setSortingField('orderDate', 'desc');
        $this->setDetailsController('Tienda\Ordenesdetalles');

        // Acciones masivas: casillas en la grilla y el menú "Seleccionados"
        // (Borrar, Exportar y esta acción propia).
        $this->addBulkAction('marcarEnviadas', 'Marcar como enviadas', 'marcarEnviada', ['icon' => 'bi-truck']);
    }

    /**
     * Acción masiva: se llama una vez por orden seleccionada, cada una en su
     * propia transacción. Devolver un texto (o raise()) marca esa orden con
     * error sin detener a las demás.
     */
    public function marcarEnviada($id, array $orden)
    {
        if ($orden['status'] === 'Cancelled') {
            return 'Está cancelada; no se puede enviar.';
        }
        if ($orden['status'] !== 'Shipped') {
            $this->db->table('orders')
                ->where('orderNumber', $id)
                ->update(['status' => 'Shipped', 'shippedDate' => date('Y-m-d')]);
        }

        return null;
    }

    /**
     * Calcula el total de una orden específica
     * 
     * @return \CodeIgniter\HTTP\Response
     */
    public function calculatotal()
    {
        $orderNumber = getInputValue('orden');

        // Validate input
        if (empty($orderNumber)) {
            return $this->respondWithError(400, 'El número de orden es requerido');
        }

        try {
            $builder = $this->db->table('orderdetails');
            $result  = $builder->select(portableSql('SUM(`quantityOrdered` * `priceEach`) AS total'), false)
                ->where('orderNumber', $orderNumber)
                ->get()
                ->getRow();

            // Una orden sin renglones (por ejemplo, tras borrar el último) vale 0;
            // antes respondía 404 y la pantalla se quedaba con el total viejo.
            $total = (float) ($result->total ?? 0);

            return $this->response->setJSON([
                'success'  => true,
                'total'    => moneyFormat($total),
                'rawTotal' => $total
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error al calcular el total de la orden: ' . $e->getMessage());
            return $this->respondWithError(500, 'Error al calcular el total');
        }
    }

    /**
     * Hook: Antes de actualizar, revisamos cambios de estado
     */
    function _beforeUpdate(&$data)
    {
        $id = oldValue('orderNumber');
        // 1. Automatización de Fecha de Envío
        // Si el usuario cambia el estado a 'Shipped' y no puso fecha, la ponemos hoy.
        if (isset($data['status']) && $data['status'] === 'Shipped') {
            // Verificamos si no enviaron ya una fecha manual
            if (empty($data['shippedDate'])) {
                $data['shippedDate'] = date('Y-m-d');
            }
        }

        // 2. Bloqueo de Cancelación
        // Si la orden ya fue enviada, impedimos cancelarla sin permiso especial
        if (isset($data['status']) && $data['status'] === 'Cancelled') {
            $ordenActual = $this->modelo->find($id);
            if ($ordenActual['status'] === 'Shipped') {
                // Ragnos capturará esto y mostrará un error bonito
                raise("No puedes cancelar una orden que ya fue enviada. Haz una devolución.");
            }
        }

        return $data;
    }

    /**
     * Hook: Integridad antes de borrar
     */
    function _beforeDelete()
    {
        $id = oldValue('orderNumber');
        // No permitir borrar órdenes enviadas, solo cancelarlas
        $orden = $this->modelo->find($id);
        if ($orden && $orden['status'] === 'Shipped') {
            raise("Por seguridad y auditoría, las órdenes enviadas no se pueden eliminar.");
        }
    }
}
