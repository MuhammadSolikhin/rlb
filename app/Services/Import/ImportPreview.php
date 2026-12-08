<?php

namespace App\Services\Import;

/**
 * Hasil pembacaan & validasi file impor, sebelum disimpan ke database.
 *
 * Setiap baris berbentuk:
 * [
 *   'row' => 5,                      // nomor baris di Excel
 *   'date' => '2026-11-01',          // null bila tidak valid
 *   'total_portions' => 220,         // X1
 *   'total_customers' => 160,        // X2
 *   'total_sales' => 5500000.0,      // opsional
 *   'usages' => [material_id => qty],// Y per bahan
 *   'errors' => ['...'],             // baris tidak disimpan bila ada error
 *   'warnings' => ['...'],
 *   'exists' => false,               // tanggal sudah ada di database
 * ]
 */
final readonly class ImportPreview
{
    /**
     * @param  list<array{id: int, name: string, unit: string, header: string}>  $materials
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $fatalErrors  Kesalahan yang membuat seluruh file tidak dapat diimpor
     * @param  list<string>  $warnings  Peringatan tingkat file (mis. kolom tidak dikenali)
     */
    public function __construct(
        public string $filename,
        public array $materials = [],
        public array $rows = [],
        public array $fatalErrors = [],
        public array $warnings = [],
    ) {}

    public static function failed(string $filename, string $message): self
    {
        return new self($filename, fatalErrors: [$message]);
    }

    /** @return list<array<string, mixed>> */
    public function validRows(): array
    {
        return array_values(array_filter($this->rows, fn (array $row): bool => $row['errors'] === []));
    }

    /** @return list<array<string, mixed>> */
    public function invalidRows(): array
    {
        return array_values(array_filter($this->rows, fn (array $row): bool => $row['errors'] !== []));
    }

    public function existingCount(): int
    {
        return count(array_filter($this->validRows(), fn (array $row): bool => $row['exists']));
    }

    public function warningCount(): int
    {
        return count(array_filter($this->rows, fn (array $row): bool => $row['warnings'] !== []));
    }

    public function canImport(): bool
    {
        return $this->fatalErrors === [] && $this->validRows() !== [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'filename' => $this->filename,
            'materials' => $this->materials,
            'rows' => $this->rows,
            'fatal_errors' => $this->fatalErrors,
            'warnings' => $this->warnings,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            filename: $data['filename'],
            materials: $data['materials'] ?? [],
            rows: $data['rows'] ?? [],
            fatalErrors: $data['fatal_errors'] ?? [],
            warnings: $data['warnings'] ?? [],
        );
    }
}
