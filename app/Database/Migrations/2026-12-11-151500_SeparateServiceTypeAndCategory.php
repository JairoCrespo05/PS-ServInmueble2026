<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class SeparateServiceTypeAndCategory extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache();

        if (! $this->db->fieldExists('tipo_servicio', 'servicios')) {
            $this->forge->addColumn('servicios', [
                'tipo_servicio' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
            ]);
        }

        $table = $this->db->protectIdentifiers('servicios', true);
        $type = $this->db->protectIdentifiers('tipo_servicio');
        $category = $this->db->protectIdentifiers('categoria');
        $conflicts = $this->db->query(
            "SELECT COUNT(*) AS total FROM {$table}"
            . " WHERE {$type} IS NOT NULL AND {$category} <> '' AND {$category} <> {$type}"
        )->getRow()->total;

        if ((int) $conflicts > 0) {
            throw new \RuntimeException('No se puede reanudar la migración: hay tipos y categorías incompatibles.');
        }

        $this->db->query(
            "UPDATE {$table} SET {$type} = {$category} WHERE {$type} IS NULL"
        );

        if ($this->db->DBDriver === 'MySQLi') {
            $legacyConstraint = $this->db->query(
                'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS'
                . ' WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ?'
                . " AND CONSTRAINT_NAME = 'ck_categoria' AND CONSTRAINT_TYPE = 'CHECK'",
                [$this->db->database, $this->db->prefixTable('servicios')]
            );

            if ($legacyConstraint->getNumRows() > 0) {
                $this->db->query("ALTER TABLE {$table} DROP CONSTRAINT " . $this->db->protectIdentifiers('ck_categoria'));
            }
        }

        $this->db->table('servicios')->update(['categoria' => '']);
    }

    public function down(): void
    {
        $this->db->query(
            'UPDATE ' . $this->db->protectIdentifiers('servicios', true)
            . ' SET ' . $this->db->protectIdentifiers('categoria')
            . ' = ' . $this->db->protectIdentifiers('tipo_servicio')
        );

        if ($this->db->DBDriver === 'SQLite3') {
            $table = $this->db->protectIdentifiers('servicios', true);
            $column = $this->db->protectIdentifiers('tipo_servicio');
            $this->db->query('ALTER TABLE ' . $table . ' DROP COLUMN ' . $column);
        } else {
            $this->forge->dropColumn('servicios', 'tipo_servicio');
        }

        $this->db->resetDataCache();
    }
}
