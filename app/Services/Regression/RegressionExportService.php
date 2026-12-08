<?php

namespace App\Services\Regression;

use App\Models\RegressionModel;
use App\Services\RegressionTrainingService;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ekspor hasil training ke Excel untuk lampiran / Bab 4 skripsi.
 *
 * Sheet "Aktual vs Prediksi" menyertakan rumus Excel (AVERAGE, SUMSQ, LINEST)
 * sehingga hasil perhitungan sistem dapat diverifikasi ulang langsung di Excel.
 */
class RegressionExportService
{
    public function __construct(
        private readonly RegressionTrainingService $training,
    ) {}

    public function build(RegressionModel $model): Spreadsheet
    {
        $model->loadMissing('material', 'details');
        $result = $this->training->recompute($model);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setTitle('Hasil Regresi '.$model->material->name);

        $this->summarySheet($spreadsheet->getActiveSheet(), $model);
        $this->detailSheet($spreadsheet->createSheet(), $model);
        $this->matrixSheet($spreadsheet->createSheet(), $model, $result);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function filename(RegressionModel $model): string
    {
        return 'regresi-'.Str::slug($model->material->name).'-model-'.$model->id.'.xlsx';
    }

    private function summarySheet(Worksheet $sheet, RegressionModel $model): void
    {
        $sheet->setTitle('Ringkasan');

        $rows = [
            ['HASIL REGRESI LINEAR BERGANDA'],
            [],
            ['Bahan baku', $model->material->name.' ('.$model->material->unit.')'],
            ['Periode data latih', $model->data_start_date?->format('Y-m-d').' s.d. '.$model->data_end_date?->format('Y-m-d')],
            ['Jumlah data (n)', $model->sample_size],
            ['Variabel Y', 'Pemakaian '.$model->material->name.' per hari'],
        ];
        foreach ($model->feature_names as $i => $name) {
            $rows[] = ['Variabel X'.($i + 1), $name];
        }
        $rows[] = [];
        $rows[] = ['Persamaan regresi', $model->equation(4)];
        $rows[] = [];
        $rows[] = ['Parameter', 'Koefisien (b)', 'Std. Error', 't hitung'];

        $parameters = [$model->intercept, ...$model->coefficients];
        foreach ($parameters as $j => $value) {
            $rows[] = [
                $j === 0 ? 'b0 (konstanta)' : 'b'.$j.' ('.$model->feature_names[$j - 1].')',
                $value,
                $model->standard_errors[$j] ?? null,
                $model->t_statistics[$j] ?? null,
            ];
        }

        $rows[] = [];
        $rows[] = ['Metrik evaluasi', 'Nilai'];
        $rows[] = ['R Square (R²)', $model->r_squared];
        $rows[] = ['Adjusted R Square', $model->adjusted_r_squared];
        $rows[] = ['F hitung', $model->f_statistic];
        $rows[] = ['MAE', $model->mae];
        $rows[] = ['MSE', $model->mse];
        $rows[] = ['RMSE', $model->rmse];
        $rows[] = ['MAPE (%)', $model->mape];
        $rows[] = ['Kategori akurasi (MAPE, Lewis 1982)', $model->mapeCategory() ?? '-'];

        $sheet->fromArray($rows, null, 'A1', true);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getColumnDimension('A')->setWidth(38);
        foreach (['B', 'C', 'D'] as $column) {
            $sheet->getColumnDimension($column)->setWidth(20);
        }
        $sheet->getStyle('B1:D'.count($rows))->getNumberFormat()->setFormatCode('0.000000');
        $sheet->getStyle('B5')->getNumberFormat()->setFormatCode('0');
    }

    private function detailSheet(Worksheet $sheet, RegressionModel $model): void
    {
        $sheet->setTitle('Aktual vs Prediksi');

        $k = count($model->feature_names);
        $header = ['No', 'Tanggal'];
        foreach ($model->feature_names as $i => $name) {
            $header[] = 'X'.($i + 1).' '.$name;
        }
        array_push($header, 'Y Aktual', 'Y Prediksi', 'Residual (e)', '|e|', 'e²', 'APE (%)');
        $sheet->fromArray($header, null, 'A1');
        $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($header)).'1')->getFont()->setBold(true);

        $row = 2;
        foreach ($model->details->sortBy('date')->values() as $i => $detail) {
            $sheet->fromArray([
                $i + 1,
                $detail->date->format('Y-m-d'),
                ...$detail->features,
                $detail->actual,
                $detail->predicted,
                $detail->residual,
                abs($detail->residual),
                $detail->residual ** 2,
                $detail->ape,
            ], null, "A{$row}", true);
            $row++;
        }

        $last = $row - 1;
        $col = fn (int $offset): string => Coordinate::stringFromColumnIndex(2 + $k + $offset);
        [$y, $predicted, $abs, $sq, $ape] = [$col(1), $col(2), $col(4), $col(5), $col(6)];
        $xRange = 'C2:'.Coordinate::stringFromColumnIndex(2 + $k).$last;

        // Rumus Excel untuk verifikasi manual
        $summaryRow = $last + 2;
        $formulas = [
            ['MAE', "=AVERAGE({$abs}2:{$abs}{$last})"],
            ['MSE', "=AVERAGE({$sq}2:{$sq}{$last})"],
            ['RMSE', "=SQRT(AVERAGE({$sq}2:{$sq}{$last}))"],
            ['MAPE (%)', "=AVERAGE({$ape}2:{$ape}{$last})"],
            ['R² (RSQ aktual vs prediksi)', "=RSQ({$y}2:{$y}{$last},{$predicted}2:{$predicted}{$last})"],
            ['b0 (cek LINEST)', "=INDEX(LINEST({$y}2:{$y}{$last},{$xRange}),1,".($k + 1).')'],
        ];
        foreach ($formulas as $i => [$label, $formula]) {
            $sheet->setCellValue([1, $summaryRow + $i], $label);
            $sheet->setCellValue([3, $summaryRow + $i], $formula);
            $sheet->getStyle([1, $summaryRow + $i])->getFont()->setBold(true);
        }
        $sheet->setCellValue([1, $summaryRow + count($formulas) + 1],
            'Catatan: LINEST mengembalikan koefisien dalam urutan terbalik (bk ... b1, b0).');

        $sheet->getColumnDimension('B')->setWidth(12);
        foreach (range(3, count($header)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(16);
        }
        $sheet->freezePane('C2');
    }

    private function matrixSheet(Worksheet $sheet, RegressionModel $model, RegressionResult $result): void
    {
        $sheet->setTitle('Perhitungan Matriks');

        $labels = ['b0', ...array_map(fn ($i) => 'b'.($i + 1), array_keys($model->feature_names))];
        $row = 1;

        $sheet->setCellValue([1, $row++], 'Rumus: b = (XᵀX)⁻¹ XᵀY');
        $row++;

        foreach ([
            'Matriks XᵀX' => $result->xtx,
            'Matriks (XᵀX)⁻¹' => $result->xtxInverse,
        ] as $title => $matrix) {
            $sheet->setCellValue([1, $row++], $title);
            $sheet->fromArray($matrix, null, 'A'.$row, true);
            $row += count($matrix) + 1;
        }

        $sheet->setCellValue([1, $row++], 'Vektor XᵀY');
        foreach ($result->xty as $value) {
            $sheet->setCellValue([1, $row++], $value);
        }
        $row++;

        $sheet->setCellValue([1, $row++], 'Koefisien b');
        foreach ($result->parameters() as $i => $value) {
            $sheet->setCellValue([1, $row], $labels[$i]);
            $sheet->setCellValue([2, $row++], $value);
        }

        foreach (range(1, count($labels)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(22);
        }
        $sheet->getStyle('A1:A3')->getFont()->setBold(true);
    }
}
