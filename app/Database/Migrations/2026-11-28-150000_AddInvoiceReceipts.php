<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddInvoiceReceipts extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('facturas', [
            'comprobante_factura' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
            ],
            'comprobante_pago' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('facturas', ['comprobante_factura', 'comprobante_pago']);
    }
}
