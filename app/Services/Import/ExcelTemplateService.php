<?php

namespace App\Services\Import;

use App\Models\Material;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Membuat file template Excel (.xlsx) untuk impor data historis.
 */
class ExcelTemplateService
{
    /** Jumlah baris yang diberi validasi tipe data di Excel. */
    private const VALIDATED_ROWS = 1000;

    public function build(): Spreadsheet
    {
        $materials = Material::orderBy('code')->orderBy('name')->get();

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator(config('app.name'))
            ->setTitle('Template Data Historis Baso A Fung');

        $this->buildDataSheet($spreadsheet->getActiveSheet(), $materials);
        $this->buildGuideSheet($spreadsheet->createSheet(), $materials);
        $this->buildMaterialSheet($spreadsheet->createSheet(), $materials);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function filename(): string
    {
        return 'template-data-historis-'.now()->format('Ymd').'.xlsx';
    }

    /**
     * @param  Collection<int, Material>  $materials
     */
    private function buildDataSheet(Worksheet $sheet, Collection $materials): void
    {
        $sheet->setTitle(DatasetColumns::SHEET_DATA);

        $headers = array_values(DatasetColumns::HEADERS);
        foreach ($materials as $material) {
            $headers[] = DatasetColumns::materialHeader($material);
        }

        foreach ($headers as $i => $header) {
            $sheet->setCellValue([$i + 1, 1], $header);
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        $lastRow = self::VALIDATED_ROWS + 1;

        // Gaya judul kolom
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
        ]);
        // Kolom bahan (Y) diberi warna berbeda dari kolom X
        if ($materials->isNotEmpty()) {
            $sheet->getStyle("E1:{$lastColumn}1")->getFill()->getStartColor()->setRGB('047857');
        }
        $sheet->freezePane('B2');
        $sheet->setAutoFilter("A1:{$lastColumn}1");

        // Format angka & tanggal
        $sheet->getStyle("A2:A{$lastRow}")->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->getStyle("B2:C{$lastRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER);
        $sheet->getStyle("D2:D{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

        // Validasi data agar kesalahan input tertangkap sejak di Excel
        $this->addValidation($sheet, "A2:A{$lastRow}", DataValidation::TYPE_DATE, '36526', 'Tanggal harus berupa tanggal (contoh: 2026-11-01).', DataValidation::OPERATOR_GREATERTHANOREQUAL);
        $this->addValidation($sheet, "B2:C{$lastRow}", DataValidation::TYPE_WHOLE, '0', 'Isi dengan bilangan bulat >= 0.');
        $this->addValidation($sheet, "D2:D{$lastRow}", DataValidation::TYPE_DECIMAL, '0', 'Isi dengan angka >= 0 (boleh dikosongkan).');
        if ($materials->isNotEmpty()) {
            $this->addValidation($sheet, "E2:{$lastColumn}{$lastRow}", DataValidation::TYPE_DECIMAL, '0', 'Isi pemakaian bahan dengan angka >= 0.');
        }

        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth($column === 1 ? 14 : max(14, mb_strlen($headers[$column - 1]) + 2));
        }
    }

    /**
     * @param  Collection<int, Material>  $materials
     */
    private function buildGuideSheet(Worksheet $sheet, Collection $materials): void
    {
        $sheet->setTitle(DatasetColumns::SHEET_GUIDE);

        $firstMaterial = $materials->first();
        $lines = [
            ['PETUNJUK PENGISIAN DATA HISTORIS', true],
            ['', false],
            ['1. Isi data pada sheet "'.DatasetColumns::SHEET_DATA.'", satu baris untuk satu hari.', false],
            ['2. Jangan mengubah judul kolom pada baris pertama.', false],
            ['3. Tanggal: format YYYY-MM-DD (contoh 2026-11-01) atau DD/MM/YYYY (contoh 01/11/2026).', false],
            ['4. Jumlah Porsi (X1): total porsi yang terjual pada hari itu (bilangan bulat).', false],
            ['5. Jumlah Pelanggan (X2): total pelanggan pada hari itu (bilangan bulat).', false],
            ['6. Total Penjualan (Rp): opsional, hanya sebagai informasi (tidak dipakai di regresi).', false],
            ['7. Kolom bahan (hijau): jumlah PEMAKAIAN bahan pada hari itu (Y), dalam satuan di dalam kurung.', false],
            ['   Kolom bahan yang dikosongkan dianggap tidak tercatat dan dilewati untuk hari itu.', false],
            ['8. Satu tanggal hanya boleh muncul satu kali di dalam file.', false],
            ['9. Format file yang diterima: .xlsx, .xls, atau .csv (pemisah koma atau titik koma).', false],
            ['', false],
            ['Contoh baris:', true],
            [
                '2026-11-01 | 220 | 160 | 5500000'.($firstMaterial ? ' | 488 ('.$firstMaterial->name.')' : ''),
                false,
            ],
        ];

        foreach ($lines as $i => [$text, $bold]) {
            $sheet->setCellValue([1, $i + 1], $text);
            if ($bold) {
                $sheet->getStyle([1, $i + 1])->getFont()->setBold(true);
            }
        }
        $sheet->getColumnDimension('A')->setWidth(110);
    }

    /**
     * @param  Collection<int, Material>  $materials
     */
    private function buildMaterialSheet(Worksheet $sheet, Collection $materials): void
    {
        $sheet->setTitle(DatasetColumns::SHEET_MATERIALS);
        $sheet->fromArray(['Kode', 'Nama Bahan', 'Satuan', 'Judul Kolom di Template'], null, 'A1');
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);

        $row = 2;
        foreach ($materials as $material) {
            $sheet->fromArray([
                $material->code ?? '-',
                $material->name,
                $material->unit,
                DatasetColumns::materialHeader($material),
            ], null, "A{$row}");
            $row++;
        }

        foreach (['A' => 12, 'B' => 24, 'C' => 10, 'D' => 32] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    private function addValidation(
        Worksheet $sheet,
        string $range,
        string $type,
        string $minimum,
        string $message,
        string $operator = DataValidation::OPERATOR_GREATERTHANOREQUAL,
    ): void {
        $validation = new DataValidation;
        $validation->setType($type)
            ->setOperator($operator)
            ->setFormula1($minimum)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setErrorTitle('Data tidak valid')
            ->setError($message)
            ->setShowInputMessage(false);

        $sheet->setDataValidation($range, $validation);
    }
}
