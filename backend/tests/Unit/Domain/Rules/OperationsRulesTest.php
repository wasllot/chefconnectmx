<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Rules;

use App\Domain\Rules\BusinessRules;
use App\Domain\Rules\OperationsRules;
use App\Domain\Shared\InvariantError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Aviso de asistencia sin confirmar (A-04): anticipación configurable, nunca antes del recordatorio que pide la confirmación. */
final class OperationsRulesTest extends TestCase
{
    #[Test]
    public function el_aviso_por_defecto_es_a_12_horas_del_evento(): void
    {
        $this->assertSame(12, (new OperationsRules)->attendanceAlertHours);
        $this->assertSame(12, BusinessRules::defaults()->operations->attendanceAlertHours);
        $this->assertSame(12, BusinessRules::create(operations: ['attendanceAlertHours' => null])->operations->attendanceAlertHours);
    }

    #[Test]
    public function la_anticipacion_del_aviso_se_ajusta_desde_la_configuracion(): void
    {
        $rules = BusinessRules::create(operations: ['attendanceAlertHours' => 6]);

        $this->assertSame(6, $rules->operations->attendanceAlertHours);
        // El resto de la sección conserva sus valores.
        $this->assertSame(24, $rules->operations->attendanceReminderHours);
        $this->assertSame([168, 48, 24, 3], $rules->operations->reminderHours);
    }

    #[Test]
    public function el_aviso_puede_coincidir_con_el_recordatorio_pero_no_ir_antes_ni_ser_menor_a_una_hora(): void
    {
        $this->assertSame(24, (new OperationsRules(attendanceAlertHours: 24))->attendanceAlertHours);
        $this->assertSame(1, (new OperationsRules(attendanceAlertHours: 1))->attendanceAlertHours);

        foreach ([0, -3, 25] as $hours) {
            try {
                new OperationsRules(attendanceAlertHours: $hours);
                $this->fail("{$hours} h debía rechazarse");
            } catch (InvariantError $error) {
                $this->assertSame(['attendanceAlertHours' => $hours, 'attendanceReminderHours' => 24], $error->details);
            }
        }
    }

    #[Test]
    public function con_un_recordatorio_de_asistencia_mas_corto_el_aviso_por_defecto_se_ajusta_a_el(): void
    {
        // Configurar solo el recordatorio (p. ej. a 6 h) no rompe el arranque: el aviso baja a esas mismas horas.
        $this->assertSame(6, BusinessRules::create(operations: ['attendanceReminderHours' => 6])->operations->attendanceAlertHours);

        // Pero un aviso explícito antes del recordatorio es un error de configuración.
        $this->expectException(InvariantError::class);
        BusinessRules::create(operations: ['attendanceReminderHours' => 6, 'attendanceAlertHours' => 12]);
    }

    #[Test]
    public function el_ajuste_debe_ser_un_entero(): void
    {
        $this->expectException(InvariantError::class);
        BusinessRules::fromOverrides(['operations' => ['attendanceAlertHours' => '12']]);
    }
}
