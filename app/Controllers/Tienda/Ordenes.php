<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Ordenes extends RDatasetController
{
    /** Etiquetas de estado en el idioma de la interfaz; las claves son los valores guardados. */
    public static function statuses(): array
    {
        return [
            'Shipped'    => lang('Demo.status_shipped'),
            'Resolved'   => lang('Demo.status_resolved'),
            'Cancelled'  => lang('Demo.status_cancelled'),
            'On Hold'    => lang('Demo.status_on_hold'),
            'Disputed'   => lang('Demo.status_disputed'),
            'In Process' => lang('Demo.status_in_process'),
        ];
    }

    function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle(lang('Demo.purchase_orders'));
        $this->setTableName('orders');
        $this->setIdField('orderNumber');
        $this->setAutoIncrement(false);

        $this->addField('orderNumber', ['label' => lang('Demo.order_number'), 'rules' => 'required|is_unique']);
        $this->addField('orderDate', ['label' => lang('Demo.order_date'), 'rules' => 'required', 'type' => 'date']);
        // requiredDate es NOT NULL en la tabla: sin 'required', MySQL guardaba una
        // fecha cero y PostgreSQL rechazaba el alta.
        $this->addField('requiredDate', ['label' => lang('Demo.required_date'), 'rules' => 'required', 'type' => 'date']);
        $this->addField('shippedDate', ['label' => lang('Demo.shipped_date'), 'rules' => '', 'type' => 'date']);

        $this->addField('status', [
            'label'   => lang('Demo.status'),
            'rules'   => 'required',
            'type'    => 'dropdown',
            'default' => 'In Process',
            'options' => self::statuses()
        ]);

        $this->addField('customerNumber', ['label' => lang('Demo.customer'), 'rules' => 'required']);
        $this->addSearch('customerNumber', 'Tienda\Clientes');

        $this->addField('comments', ['label' => lang('Demo.comments'), 'type' => 'textarea']);

        $this->addField(
            'total',
            [
                'label' => lang('Demo.total'),
                'rules' => 'disabled|money',
                'query' => 'select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`',
            ]
        );

        $this->setTableFields(['orderNumber', 'orderDate', 'status', 'customerNumber', 'total']);

        $this->setSortingField('orderDate', 'desc');
        $this->setDetailsController('Tienda\Ordenesdetalles');

        // Acciones masivas: casillas en la grilla y el menú "Seleccionados"
        // (Borrar, Exportar y esta acción propia).
        $this->addBulkAction('marcarEnviadas', lang('Demo.mark_shipped'), 'marcarEnviada', ['icon' => 'bi-truck']);
    }

    /**
     * Acción masiva: se llama una vez por orden seleccionada, cada una en su
     * propia transacción. Devolver un texto (o raise()) marca esa orden con
     * error sin detener a las demás.
     */
    protected function marcarEnviada($id, array $orden)
    {
        if ($orden['status'] === 'Cancelled') {
            return lang('Demo.cancelled_cannot_ship');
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
            return $this->respondWithError(400, lang('Demo.order_number_required'));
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
            return $this->respondWithError(500, lang('Demo.total_error'));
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
                raise(lang('Demo.cannot_cancel_shipped'));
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
            raise(lang('Demo.cannot_delete_shipped'));
        }
    }
}
