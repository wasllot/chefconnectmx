<?php

declare(strict_types=1);

namespace App\Http\Requests\Panels;

use App\Application\Actor;
use App\Application\Ports\ClaimStatus;
use App\Application\Ports\RefundStatus;
use App\Application\ReadModels\Panels\AdminTable;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Panels\TableFilters;
use App\Application\UseCases\Panels\Admin\ListAdminTableInput;
use App\Application\UserRole;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\ClaimType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Consulta de una tabla del administrador (`GET /panel/admin/{tabla}` y su `/export`): paginación, búsqueda, orden y los filtros
 * de esa tabla (ver docs/API-PANELS.md). Las listas van separadas por comas; un valor fuera de lo permitido → `422`.
 */
final class AdminTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function table(): AdminTable
    {
        return AdminTable::from((string) $this->route('table'));
    }

    /** @return array<string, list<string|ValidationRule|Closure|\Stringable>> */
    public function rules(): array
    {
        $table = $this->table();
        // `type` es el tipo de aliado en la tabla de aliados y el tipo de reclamación en la de reclamaciones.
        $types = match ($table) {
            AdminTable::Allies => self::values(AllyType::cases()),
            AdminTable::Claims => self::values(ClaimType::cases()),
            default => [],
        };

        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.PageRequest::MAX_PER_PAGE],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', Rule::in($table->sortKeys())],
            'dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'status' => ['nullable', 'string', self::listOf(self::statusesOf($table))],
            'role' => ['nullable', 'string', self::listOf(self::values(UserRole::cases()))],
            'allyType' => ['nullable', 'string', Rule::enum(AllyType::class)],
            'type' => ['nullable', 'string', Rule::in($types)],
            'zone' => ['nullable', 'string', 'max:120'],
            'allyId' => ['nullable', 'uuid'],
            'dinerId' => ['nullable', 'uuid'],
            'actorId' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'dateField' => ['nullable', 'string', Rule::in(['startsAt', 'createdAt'])],
            'published' => ['nullable', 'string', Rule::in(['true', 'false'])],
            'visible' => ['nullable', 'string', Rule::in(['true', 'false'])],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'action' => ['nullable', 'string', 'max:100'],
            'entity' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @param  bool  $export  Toda la consulta (hasta `PageRequest::EXPORT_ROWS` filas) en lugar de una página. */
    public function toInput(Actor $actor, bool $export = false): ListAdminTableInput
    {
        $table = $this->table();
        $dir = $this->text('dir');
        $page = new PageRequest(
            page: (int) ($this->validated('page') ?? 1),
            perPage: (int) ($this->validated('perPage') ?? PageRequest::DEFAULT_PER_PAGE),
            q: $this->text('q'),
            sort: $this->text('sort'),
            descending: $dir === null ? null : $dir === 'desc',
        );

        $type = $this->text('type');
        $allyType = $this->text('allyType') ?? ($table === AdminTable::Allies ? $type : null);

        $filters = new TableFilters(
            statuses: $this->list('status'),
            allyType: $allyType === null ? null : AllyType::from($allyType),
            zone: $this->text('zone'),
            allyId: self::lower($this->text('allyId')),
            dinerId: self::lower($this->text('dinerId')),
            range: $this->range(),
            dateField: $this->text('dateField') ?? 'startsAt',
            published: self::bool($this->text('published')),
            roles: array_map(static fn (string $role): UserRole => UserRole::from($role), $this->list('role')),
            claimType: $table === AdminTable::Claims ? $type : null,
            visible: self::bool($this->text('visible')),
            rating: $this->validated('rating') === null ? null : (int) $this->validated('rating'),
            action: $this->text('action'),
            entity: $this->text('entity'),
            actorId: self::lower($this->text('actorId')),
        );

        return new ListAdminTableInput($actor, $table, $filters, $export ? $page->forExport() : $page);
    }

    /**
     * El periodo de `from`/`to`; si solo llega una de las dos, abarca `DateRange::MAX_DAYS` días desde (o hasta) ella.
     *
     * @throws ValidationException si el periodo pasa del máximo
     */
    private function range(): ?DateRange
    {
        $from = $this->text('from');
        $to = $this->text('to');
        if ($from === null && $to === null) {
            return null;
        }
        $from ??= DateRange::shiftDate((string) $to, -(DateRange::MAX_DAYS - 1));
        $to ??= DateRange::shiftDate((string) $from, DateRange::MAX_DAYS - 1);
        $range = DateRange::fromLocalDates((string) $from, (string) $to);
        if ($range->isErr()) {
            throw ValidationException::withMessages(['to' => [$range->error()->getMessage()]]);
        }

        return $range->value();
    }

    private function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return list<string> */
    private function list(string $key): array
    {
        $value = $this->text($key);

        return $value === null ? [] : array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== '')));
    }

    /** @return list<string> */
    private static function statusesOf(AdminTable $table): array
    {
        return match ($table) {
            AdminTable::Bookings => self::values(BookingStatus::cases()),
            AdminTable::Allies => self::values(AllyStatus::cases()),
            AdminTable::Refunds => self::values(RefundStatus::cases()),
            AdminTable::Claims => self::values(ClaimStatus::cases()),
            default => [],
        };
    }

    /**
     * @param  list<\BackedEnum>  $cases
     * @return list<string>
     */
    private static function values(array $cases): array
    {
        return array_map(static fn (\BackedEnum $case): string => (string) $case->value, $cases);
    }

    /**
     * Regla: lista separada por comas cuyos elementos están todos en `$allowed`.
     *
     * @param  list<string>  $allowed
     */
    private static function listOf(array $allowed): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($allowed): void {
            foreach (explode(',', (string) $value) as $item) {
                $item = trim($item);
                if ($item !== '' && ! in_array($item, $allowed, true)) {
                    $fail("El valor {$item} no es válido para {$attribute}.");
                }
            }
        };
    }

    private static function bool(?string $value): ?bool
    {
        return $value === null ? null : $value === 'true';
    }

    private static function lower(?string $value): ?string
    {
        return $value === null ? null : strtolower($value);
    }
}
