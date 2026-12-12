<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Seo;

use App\Domain\Seo\SeoTemplateRenderer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SeoTemplateRendererTest extends TestCase
{
    #[Test]
    public function sustituye_las_variables_y_el_separador(): void
    {
        $this->assertSame(
            'Mariana Ortega, chef privado en Sayulita · ChefConnectMX',
            SeoTemplateRenderer::render('%%ally_name%%, %%ally_type%% privado en %%zone%% %%sep%% %%sitename%%', [
                'ally_name' => 'Mariana Ortega', 'ally_type' => 'chef', 'zone' => 'Sayulita', 'sitename' => 'ChefConnectMX',
            ], '·'),
        );
    }

    #[Test]
    public function una_variable_desconocida_o_vacia_se_omite_y_los_separadores_se_colapsan(): void
    {
        $this->assertSame('Nosotros · ChefConnectMX', SeoTemplateRenderer::render('%%title%% %%sep%% %%nada%% %%sep%% %%sitename%%', ['title' => 'Nosotros', 'sitename' => 'ChefConnectMX'], '·'));
        $this->assertSame('ChefConnectMX', SeoTemplateRenderer::render('%%sep%% %%title%% %%sep%% %%sitename%% %%sep%%', ['sitename' => 'ChefConnectMX'], '·'));
        $this->assertSame('', SeoTemplateRenderer::render('%%excerpt%%', [], '·'));
    }

    #[Test]
    public function limpia_puntuacion_y_espacios_y_pone_mayuscula_inicial(): void
    {
        $this->assertSame(
            'Chef privado en Sayulita: cocina de autor. Reserva con ChefConnectMX.',
            SeoTemplateRenderer::render('%%ally_type%% privado en %%zone%%: %%excerpt%%. Reserva con %%sitename%%.', [
                'ally_type' => 'chef', 'zone' => 'Sayulita', 'excerpt' => 'cocina de autor.', 'sitename' => 'ChefConnectMX',
            ], '·'),
        );
        $this->assertSame('Chef privado en', SeoTemplateRenderer::render('%%ally_type%% privado en %%zone%%:', ['ally_type' => 'chef'], '·'));
    }

    #[Test]
    public function las_variables_no_distinguen_mayusculas_y_respetan_el_separador_configurado(): void
    {
        $this->assertSame('Año 2027 | Sitio', SeoTemplateRenderer::render('Año %%CurrentYear%% %%sep%% %%SITENAME%%', ['currentyear' => '2027', 'sitename' => 'Sitio'], '|'));
    }
}
