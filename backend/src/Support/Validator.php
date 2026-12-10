<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ValidationException;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Validador liviano con mensajes en español.
 *
 * Cada método agrega uno o más errores y devuelve la instancia para encadenar.
 * validate() lanza ValidationException (HTTP 422) si hay errores.
 *
 * Reglas disponibles:
 *   required, string, email, phone, integer, in, date, exists, unique.
 *
 * Ejemplo:
 *   (new Validator($data))
 *       ->required('nombre', 'nombre')
 *       ->string('nombre', 'nombre', 2, 120)
 *       ->validate();
 */
final class Validator
{
    /** @var array<string, array<int, string>> */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    /** Exige que el campo venga y no esté vacío. */
    public function required(string $field, string $label): self
    {
        $value = $this->value($field);

        if ($value === null || (is_string($value) && trim($value) === '')) {
            $this->add($field, "El campo {$label} es obligatorio.");
        }

        return $this;
    }

    /**
     * Valida un string y su longitud. Si el campo no vino o está vacío,
     * no hace nada (combinar con required cuando sea obligatorio).
     */
    public function string(string $field, string $label, int $min = 1, int $max = 255): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        if (!is_string($value)) {
            $this->add($field, "El campo {$label} debe ser texto.");

            return $this;
        }

        $length = mb_strlen($value);

        if ($length < $min) {
            $this->add($field, "El campo {$label} debe tener al menos {$min} caracteres.");
        }

        if ($length > $max) {
            $this->add($field, "El campo {$label} no puede superar los {$max} caracteres.");
        }

        return $this;
    }

    public function email(string $field, string $label = 'email'): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->add($field, "El campo {$label} no tiene un formato válido.");
        }

        return $this;
    }

    public function phone(string $field, string $label = 'teléfono'): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        if (!is_string($value)) {
            $this->add($field, "El campo {$label} debe ser texto.");

            return $this;
        }

        $digits = preg_replace('/\D/', '', $value) ?? '';

        if (!preg_match('/^[0-9+()\-\s]+$/', $value) || strlen($digits) < 6 || strlen($digits) > 20) {
            $this->add($field, "El campo {$label} no tiene un formato válido.");
        }

        return $this;
    }

    public function integer(string $field, string $label): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            $this->add($field, "El campo {$label} debe ser un número entero.");
        }

        return $this;
    }

    public function in(string $field, string $label, array $allowed): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $this->add($field, "El campo {$label} no es válido.");
        }

        return $this;
    }

    public function date(string $field, string $label, bool $notFuture = false): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        $parsed = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            $this->add($field, "El campo {$label} debe tener el formato AAAA-MM-DD.");

            return $this;
        }

        if ($notFuture && $value > date('Y-m-d')) {
            $this->add($field, "El campo {$label} no puede ser una fecha futura.");
        }

        return $this;
    }

    /**
     * @param class-string<Model> $modelClass
     */
    /** Verifica que el valor exista en otra tabla (clave foránea). */
    public function exists(string $field, string $label, string $modelClass, string $column = 'id', ?string $message = null): self
    {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        if (!$modelClass::query()->where($column, $value)->exists()) {
            $this->add($field, $message ?? "El/la {$label} indicado/a no existe.");
        }

        return $this;
    }

    /**
     * @param class-string<Model> $modelClass
     */
    /**
     * Verifica que el valor no esté repetido en la tabla.
     * En ediciones, pasar el id propio en $ignoreId para no chocar consigo mismo.
     */
    public function unique(
        string $field,
        string $label,
        string $modelClass,
        string $column,
        ?int $ignoreId = null,
        ?string $message = null
    ): self {
        $value = $this->value($field);

        if ($value === null || $value === '') {
            return $this;
        }

        $query = $modelClass::query()->where($column, $value);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            $this->add($field, $message ?? "El valor de {$label} ya está registrado.");
        }

        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, array<int, string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @throws ValidationException
     */
    public function validate(): void
    {
        if ($this->fails()) {
            throw new ValidationException($this->errors);
        }
    }

    private function value(string $field): mixed
    {
        return $this->data[$field] ?? null;
    }

    private function add(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
