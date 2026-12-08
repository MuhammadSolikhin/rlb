@php
    $fmt = fn ($value, $decimals = 4) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    $unit = $model->material->unit;
    $k = count($model->coefficients);
    $df = $model->sample_size - $k - 1;
    $parameters = [$model->intercept, ...$model->coefficients];
    $parameterLabels = ['b0 (konstanta)'];
    foreach ($model->feature_names as $i => $name) {
        $parameterLabels[] = 'b'.($i + 1).' — '.$name.' (X'.($i + 1).')';
    }
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Model #{{ $model->id }} — {{ $model->material->name }}
                @if ($model->is_active)
                    <span class="ml-2 align-middle px-2 py-0.5 rounded text-xs font-semibold bg-green-100 text-green-800">Aktif</span>
                @endif
            </h2>
            <div class="flex items-center gap-3">
                <a href="{{ route('regression.index') }}" class="text-sm text-gray-600 hover:text-gray-900">&larr; Kembali</a>
                @unless ($model->is_active)
                    <form method="POST" action="{{ route('regression.activate', $model) }}">
                        @csrf
                        <button type="submit" class="bg-white border border-green-600 text-green-700 hover:bg-green-50 font-semibold py-2 px-4 rounded text-sm">Jadikan Model Aktif</button>
                    </form>
                @endunless
                <a href="{{ route('regression.export', $model) }}" class="bg-green-700 hover:bg-green-800 text-white font-semibold py-2 px-4 rounded text-sm">
                    Unduh Hasil (.xlsx)
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">
                    {{ session('success') }}
                </div>
            @endif

            @unless ($model->hasEnoughSamples())
                <div class="bg-amber-50 border border-amber-300 text-amber-800 px-4 py-3 rounded text-sm">
                    Model ini hanya dibentuk dari {{ $model->sample_size }} hari data. Disarankan minimal
                    {{ \App\Services\RegressionTrainingService::RECOMMENDED_MIN_SAMPLES }} hari agar hasilnya dapat diandalkan.
                </div>
            @endunless

            {{-- Persamaan --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <p class="text-sm text-gray-500">Persamaan regresi</p>
                <p class="mt-2 text-2xl md:text-3xl font-mono font-semibold text-gray-900 break-words">
                    Ŷ = {{ $fmt($model->intercept) }}
                    @foreach ($model->coefficients as $i => $b)
                        {{ $b < 0 ? '−' : '+' }} {{ $fmt(abs($b)) }}X{{ $i + 1 }}
                    @endforeach
                </p>
                <dl class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-2 text-sm text-gray-600">
                    <div><dt class="inline font-semibold text-gray-800">Ŷ</dt> <dd class="inline">= prediksi pemakaian {{ $model->material->name }} per hari ({{ $unit }})</dd></div>
                    @foreach ($model->feature_names as $i => $name)
                        <div><dt class="inline font-semibold text-gray-800">X{{ $i + 1 }}</dt> <dd class="inline">= {{ $name }}</dd></div>
                    @endforeach
                </dl>
                <ul class="mt-4 text-sm text-gray-700 list-disc pl-5 space-y-1">
                    <li>Konstanta b0 = {{ $fmt($model->intercept) }}: nilai Ŷ bila semua X bernilai 0.</li>
                    @foreach ($model->coefficients as $i => $b)
                        <li>
                            Setiap kenaikan 1 {{ ['Jumlah Porsi' => 'porsi', 'Jumlah Pelanggan' => 'pelanggan'][$model->feature_names[$i]] ?? 'satuan X'.($i + 1) }}
                            {{ $b >= 0 ? 'menambah' : 'mengurangi' }} kebutuhan sebesar {{ $fmt(abs($b)) }} {{ $unit }},
                            dengan asumsi variabel lain tetap.
                        </li>
                    @endforeach
                </ul>
                <p class="mt-4 text-xs text-gray-500">
                    Data latih: {{ $model->data_start_date?->format('Y-m-d') }} s.d. {{ $model->data_end_date?->format('Y-m-d') }}
                    ({{ $model->sample_size }} hari) · dilatih {{ $model->created_at->format('Y-m-d H:i') }}{{ $model->user ? ' oleh '.$model->user->name : '' }}
                </p>
            </div>

            {{-- Metrik --}}
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">R²</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $fmt($model->r_squared) }}</p>
                    @if ($model->r_squared !== null)
                        <p class="mt-1 text-xs text-gray-500">{{ $fmt($model->r_squared * 100, 2) }}% variasi pemakaian dijelaskan oleh X</p>
                    @endif
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">Adjusted R²</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $fmt($model->adjusted_r_squared) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">MAPE</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $fmt($model->mape, 2) }}%</p>
                    <p class="mt-1 text-xs font-semibold {{ in_array($model->mapeCategory(), ['Sangat baik', 'Baik']) ? 'text-green-700' : 'text-amber-700' }}">{{ $model->mapeCategory() ?? '—' }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">MAE</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $fmt($model->mae, 3) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $unit }} per hari</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">RMSE</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $fmt($model->rmse, 3) }}</p>
                    <p class="mt-1 text-xs text-gray-500">MSE {{ $fmt($model->mse, 3) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">F hitung</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $fmt($model->f_statistic, 2) }}</p>
                    <p class="mt-1 text-xs text-gray-500">df = ({{ $k }}, {{ $df }})</p>
                </div>
            </div>
            <p class="text-xs text-gray-500 -mt-3">
                Kategori MAPE (Lewis, 1982): &lt; 10% sangat baik, 10–20% baik, 20–50% cukup, &gt; 50% buruk.
            </p>

            {{-- Koefisien & uji t --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6 overflow-x-auto">
                <h3 class="text-lg font-semibold text-gray-900 mb-1">Koefisien Regresi</h3>
                <p class="text-sm text-gray-600 mb-4">
                    Bandingkan |t hitung| dengan t tabel pada derajat bebas {{ $df }} (n − k − 1) untuk uji t, dan F hitung dengan
                    F tabel df ({{ $k }}, {{ $df }}) untuk uji F.
                </p>
                <table class="w-full text-sm text-left text-gray-600">
                    <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                        <tr>
                            <th class="px-4 py-2">Parameter</th>
                            <th class="px-4 py-2 text-right">Koefisien</th>
                            <th class="px-4 py-2 text-right">Std. Error</th>
                            <th class="px-4 py-2 text-right">t hitung</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parameters as $j => $value)
                            <tr class="border-b">
                                <td class="px-4 py-2 font-medium text-gray-900">{{ $parameterLabels[$j] }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ $fmt($value, 6) }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ $fmt($model->standard_errors[$j] ?? null, 6) }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ $fmt($model->t_statistics[$j] ?? null, 4) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Grafik --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Aktual vs Prediksi</h3>
                <div class="relative h-80">
                    <canvas id="regressionChart"></canvas>
                </div>
            </div>

            {{-- Perhitungan matriks --}}
            @if ($matrices)
                <details class="bg-white shadow-sm sm:rounded-lg p-6">
                    <summary class="cursor-pointer text-lg font-semibold text-gray-900">Perhitungan Matriks: b = (XᵀX)⁻¹ XᵀY</summary>
                    <div class="mt-4 grid grid-cols-1 lg:grid-cols-2 gap-6 text-sm">
                        @foreach (['XᵀX' => $matrices->xtx, '(XᵀX)⁻¹' => $matrices->xtxInverse] as $title => $matrix)
                            <div class="overflow-x-auto">
                                <p class="font-semibold text-gray-800 mb-2">{{ $title }}</p>
                                <table class="font-mono text-xs border border-gray-200">
                                    @foreach ($matrix as $row)
                                        <tr>
                                            @foreach ($row as $cell)
                                                <td class="px-3 py-1 border border-gray-100 text-right">{{ $fmt($cell, abs($cell) >= 1000 ? 2 : 8) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </table>
                            </div>
                        @endforeach
                        <div>
                            <p class="font-semibold text-gray-800 mb-2">XᵀY</p>
                            <table class="font-mono text-xs border border-gray-200">
                                @foreach ($matrices->xty as $cell)
                                    <tr><td class="px-3 py-1 border border-gray-100 text-right">{{ $fmt($cell, 4) }}</td></tr>
                                @endforeach
                            </table>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-800 mb-2">b = (XᵀX)⁻¹ XᵀY</p>
                            <table class="font-mono text-xs border border-gray-200">
                                @foreach ($matrices->parameters() as $j => $cell)
                                    <tr>
                                        <td class="px-3 py-1 border border-gray-100">b{{ $j }}</td>
                                        <td class="px-3 py-1 border border-gray-100 text-right">{{ $fmt($cell, 6) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    </div>
                </details>
            @endif

            {{-- Tabel detail --}}
            <div class="bg-white shadow-sm sm:rounded-lg">
                <div class="p-6 overflow-x-auto">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Tabel Aktual vs Prediksi ({{ $details->count() }} hari)</h3>
                    <div class="max-h-[32rem] overflow-y-auto">
                        <table class="w-full text-sm text-left text-gray-600">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b sticky top-0">
                                <tr>
                                    <th class="px-3 py-2">No</th>
                                    <th class="px-3 py-2">Tanggal</th>
                                    @foreach ($model->feature_names as $i => $name)
                                        <th class="px-3 py-2 text-right">X{{ $i + 1 }}</th>
                                    @endforeach
                                    <th class="px-3 py-2 text-right">Y aktual</th>
                                    <th class="px-3 py-2 text-right">Ŷ prediksi</th>
                                    <th class="px-3 py-2 text-right">Residual</th>
                                    <th class="px-3 py-2 text-right">APE (%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($details as $i => $detail)
                                    <tr class="border-b">
                                        <td class="px-3 py-1.5 text-gray-400">{{ $i + 1 }}</td>
                                        <td class="px-3 py-1.5 whitespace-nowrap">{{ $detail->date->format('Y-m-d') }}</td>
                                        @foreach ($detail->features as $x)
                                            <td class="px-3 py-1.5 text-right">{{ $fmt($x, 0) }}</td>
                                        @endforeach
                                        <td class="px-3 py-1.5 text-right">{{ $fmt($detail->actual, 2) }}</td>
                                        <td class="px-3 py-1.5 text-right">{{ $fmt($detail->predicted, 2) }}</td>
                                        <td class="px-3 py-1.5 text-right {{ $detail->residual < 0 ? 'text-red-600' : '' }}">{{ $fmt($detail->residual, 2) }}</td>
                                        <td class="px-3 py-1.5 text-right">{{ $fmt($detail->ape, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('regression.destroy', $model) }}"
                  onsubmit="return confirm('Hapus model #{{ $model->id }}?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm text-red-600 hover:text-red-800">Hapus model ini</button>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const data = @json($chart);
            new Chart(document.getElementById('regressionChart'), {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [
                        { label: 'Aktual (Y)', data: data.actual, borderColor: '#2563eb', backgroundColor: '#2563eb', borderWidth: 2, pointRadius: 2, tension: 0.2 },
                        { label: 'Prediksi (Ŷ)', data: data.predicted, borderColor: '#f59e0b', backgroundColor: '#f59e0b', borderWidth: 2, borderDash: [6, 4], pointRadius: 0, tension: 0.2 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: { y: { title: { display: true, text: @json('Pemakaian ('.$unit.')') } } },
                },
            });
        });
    </script>
</x-app-layout>
