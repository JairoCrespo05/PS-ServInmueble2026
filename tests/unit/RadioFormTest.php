<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class RadioFormTest extends CIUnitTestCase
{
    public function testPropertyStatusRetainsSubmittedValue(): void
    {
        session()->setFlashdata('formData', ['estado' => 'Ocupado']);

        $xpath = $this->renderXPath('inmuebles/index', [
            'inmuebles' => [],
            'facturasPendientesPorInmueble' => [],
            'resumen' => ['total' => 0, 'disponibles' => 0, 'superficie_total' => 0, 'servicios_activos' => 0],
        ]);

        $this->assertSame(1, $xpath->query('//fieldset[legend="Estado"]//input[@type="radio" and @name="estado" and @value="Ocupado" and @checked]')->length);
        $this->assertSame(3, $xpath->query('//fieldset[legend="Estado"]//input[@type="radio" and @name="estado"]')->length);
        $this->assertSame(0, $xpath->query('//fieldset[legend="Estado"]//input[@value="Activo" or @value="Inactivo"]')->length);
        $this->assertSame(0, $xpath->query('//select[@name="estado"]')->length);
        $this->assertSame(1, $xpath->query('//section[@aria-labelledby="property-form-section"]//input[@name="alias_nombre"]')->length);
        $this->assertSame(1, $xpath->query('//section[@aria-labelledby="address-form-section"]//select[@name="provincia"]')->length);
    }

    public function testNewPropertyDefaultsToDisponible(): void
    {
        $xpath = $this->renderXPath('inmuebles/index', [
            'inmuebles' => [],
            'facturasPendientesPorInmueble' => [],
            'resumen' => ['total' => 0, 'disponibles' => 0, 'superficie_total' => 0, 'servicios_activos' => 0],
        ]);
        $this->assertSame(1, $xpath->query('//input[@name="estado" and @value="Disponible" and @checked]')->length);
    }

    public function testAssociationStatusRetainsSubmittedValue(): void
    {
        $xpath = $this->renderXPath('servicios/index', [
            'servicios' => [],
            'catalogoServicios' => [],
            'inmuebles' => [],
            'formData' => ['estado_vinculacion' => 'En Revisión'],
            'errors' => [],
            'success' => null,
            'error' => null,
            'resumen' => ['total' => 0, 'asociaciones' => 0, 'inmuebles' => 0],
            'serviceLocked' => false,
        ]);

        $this->assertSame(1, $xpath->query('//fieldset[legend="Estado operativo del vínculo"]//input[@type="radio" and @name="estado_vinculacion" and @value="En Revisión" and @checked]')->length);
        $this->assertSame(0, $xpath->query('//select[@name="estado_vinculacion"]')->length);
        $this->assertSame(1, $xpath->query('//section[@id="association-selection"]//select[@name="inmueble_id"]')->length);
        $this->assertSame(1, $xpath->query('//section[@aria-labelledby="association-form-section"]//input[@name="titular_inmueble"]')->length);
    }

    public function testServiceTypeAndCategoryPreserveFormValues(): void
    {
        $data = [
            'servicios' => [],
            'unidadesPorTipoServicio' => ['Agua' => 'm3', 'Gas' => 'm3'],
            'categoriasServicio' => ['Publico', 'Privado'],
            'formData' => ['tipo_servicio' => 'Agua', 'categoria' => 'Privado'],
            'success' => null,
            'error' => null,
        ];
        $create = $this->renderXPath('servicios/tipos', $data);
        $this->assertSame(1, $create->query('//*[@id="create-type-field"]//input[@name="tipo_servicio" and @value="Agua" and @checked and @data-unit="m3"]')->length);
        $this->assertSame(1, $create->query('//*[@id="service-category-field"]//input[@name="categoria" and @value="Privado" and @checked]')->length);
        $this->assertSame(1, $create->query('//*[@id="edit-type-field" and @hidden]')->length);
        $this->assertSame(1, $create->query('//section[@aria-labelledby="service-form-section"]//input[@name="proveedor"]')->length);

        $data['editId'] = 1;
        $data['formData']['tipo_servicio'] = 'Tipo personalizado';
        $data['formData']['categoria'] = '';
        $edit = $this->renderXPath('servicios/tipos', $data);
        $this->assertSame(1, $edit->query('//*[@id="create-type-field" and @disabled]')->length);
        $this->assertSame(1, $edit->query('//*[@id="edit-service-type" and @name="tipo_servicio" and not(@disabled)]')->length);
        $this->assertSame('Tipo personalizado', $edit->query('//*[@id="edit-service-type"]')->item(0)->getAttribute('value'));
        $this->assertSame(0, $edit->query('//*[@id="service-category-field"]//input[@checked]')->length);
    }

    private function renderXPath(string $view, array $data): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . view($view, $data));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }
}
