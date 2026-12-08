@php
    // Format Indonesia tanpa nol di belakang koma: 488,50 -> 488,5 ; 220,00 -> 220
    $fmt = function ($value, $decimals = 2) {
        if ($value === null) {
            return '—';
        }
        $text = number_format((float) $value, $decimals, ',', '.');

        return $decimals > 0 ? rtrim(rtrim($text, '0'), ',') : $text;
    };
    $withModel = $materials->filter(fn ($m) => $m->activeRegressionModel !== null);

    /** Substitusi nilai X ke persamaan, contoh: "1,4267 + 1,9355×220 + 0,3759×160". */
    $substitution = function ($prediction) use ($fmt) {
        $model = $prediction->regressionModel;
        if (! $model || ! $prediction->input_values) {
            return null;
        }
        $text = $fmt($model->intercept, 4);
        foreach ($model->coefficients as $i => $b) {
            $text .= ($b < 0 ? ' − ' : ' + ').$fmt(abs($b), 4).'×'.($prediction->input_values[$i] ?? '?');
        }

        return $text;
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Prediksi Kebutuhan Stok
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @foreach (['success' => 'bg-green-100 border-green-400 text-green-700', 'warning' => 'bg-amber-50 border-amber-300 text-amber-800', 'error' => 'bg-red-100 border-red-400 text-red-700'] as $key => $classes)
                @if (session($key))
                    <div class="border px-4 py-3 rounded {{ $classes }}" role="alert">{{ session($key) }}</div>
                @endif
            @endforeach

            @if ($withModel->isEmpty())
                <div class="bg-amber-50 border border-amber-300 text-amber-800 px-4 py-3 rounded">
                    Belum ada model regresi aktif. Lakukan training terlebih dahulu di
                    <a href="{{ route('regression.index') }}" class="underline font-semibold">menu Model Regresi</a>.
                </div>
            @endif

            {{-- Form simulasi --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6"
                 x-data="{
                     portions: @js(old('total_portions', $suggestion['portions'] ?? '')),
                     customers: @js(old('total_customers', $suggestion['customers'] ?? '')),
                     suggestion: @js($suggestion),
                     async refreshSuggestion(date) {
                         const response = await fetch(@js(route('predictions.suggest')) + '?date=' + encodeURIComponent(date), { headers: { Accept: 'application/json' } });
                         this.suggestion = response.ok ? await response.json() : null;
                     },
                     useSuggestion() {
                         if (this.suggestion) { this.portions = this.suggestion.portions; this.customers = this.suggestion.customers; }
                     },
                 }">
                <h3 class="text-lg font-semibold text-gray-900">Simulasi Prediksi</h3>
                <p class="mt-1 text-sm text-gray-600">
                    Isi perkiraan jumlah porsi (X1) dan pelanggan (X2) pada tanggal target. Kebutuhan tiap bahan dihitung dengan
                    persamaan regresi yang sedang aktif, lalu dibandingkan dengan stok saat ini.
                </p>

                <form method="POST" action="{{ route('predictions.store') }}" class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-start">
                    @csrf
                    <div>
                        <label for="material_id" class="block text-sm font-medium text-gray-700">Bahan baku</label>
                        <select name="material_id" id="material_id" required
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option value="all" @selected(old('material_id', $selectedMaterial) === 'all')>Semua bahan ({{ $withModel->count() }} bermodel)</option>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}" @selected((string) old('material_id', $selectedMaterial) === (string) $material->id) @disabled(! $material->activeRegressionModel)>
                                    {{ $material->name }}{{ $material->activeRegressionModel ? '' : ' — belum ada model' }}
                                </option>
                            @endforeach
                        </select>
                        @error('material_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="target_date" class="block text-sm font-medium text-gray-700">Tanggal target</label>
                        <input type="date" name="target_date" id="target_date" required
                               value="{{ old('target_date', $targetDate->toDateString()) }}"
                               @change="refreshSuggestion($event.target.value)"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        @error('target_date')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="total_portions" class="block text-sm font-medium text-gray-700">Rencana porsi (X1)</label>
                        <input type="number" name="total_portions" id="total_portions" min="0" required x-model="portions"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        @error('total_portions')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="total_customers" class="block text-sm font-medium text-gray-700">Rencana pelanggan (X2)</label>
                        <input type="number" name="total_customers" id="total_customers" min="0" required x-model="customers"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        @error('total_customers')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="md:col-span-4 flex flex-wrap items-center gap-4">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded text-sm">
                            Hitung Prediksi
                        </button>
                        <template x-if="suggestion">
                            <p class="text-sm text-gray-600">
                                Saran: <strong x-text="suggestion.portions"></strong> porsi,
                                <strong x-text="suggestion.customers"></strong> pelanggan
                                (<span x-text="suggestion.basis"></span>).
                                <button type="button" @click="useSuggestion()" class="text-indigo-600 hover:text-indigo-800 underline">Pakai saran</button>
                            </p>
                        </template>
                    </div>
                </form>
            </div>

            {{-- Hasil terbaru --}}
            @if ($latest->isNotEmpty())
                @php $first = $latest->first(); @endphp
                <div class="bg-white shadow-sm sm:rounded-lg">
                    <div class="p-6 overflow-x-auto">
                        <h3 class="text-lg font-semibold text-gray-900">Hasil Prediksi — {{ \Carbon\Carbon::parse($first->target_date)->locale('id')->translatedFormat('l, d F Y') }}</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            X1 = {{ $first->input_values[0] ?? '—' }} porsi, X2 = {{ $first->input_values[1] ?? '—' }} pelanggan.
                            Rekomendasi pesan = kebutuhan + stok minimum − stok saat ini (tidak kurang dari 0).
                        </p>
                        <table class="mt-4 w-full text-sm text-left text-gray-600">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                                <tr>
                                    <th class="px-4 py-2">Bahan</th>
                                    <th class="px-4 py-2">Perhitungan Ŷ</th>
                                    <th class="px-4 py-2 text-right">Kebutuhan (Ŷ)</th>
                                    <th class="px-4 py-2 text-right">Stok saat ini</th>
                                    <th class="px-4 py-2 text-right">Stok minimum</th>
                                    <th class="px-4 py-2 text-right">Rekomendasi pesan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($latest as $prediction)
                                    @php $unit = $prediction->material->unit; @endphp
                                    <tr class="border-b">
                                        <td class="px-4 py-2 font-medium text-gray-900">{{ $prediction->material->name }}</td>
                                        <td class="px-4 py-2 font-mono text-xs">{{ $substitution($prediction) }}</td>
                                        <td class="px-4 py-2 text-right font-semibold text-gray-900">{{ $fmt($prediction->predicted_quantity) }} {{ $unit }}</td>
                                        <td class="px-4 py-2 text-right">{{ $fmt($prediction->current_stock) }} {{ $unit }}</td>
                                        <td class="px-4 py-2 text-right">{{ $fmt($prediction->material->min_stock) }} {{ $unit }}</td>
                                        <td class="px-4 py-2 text-right">
                                            @if ((float) $prediction->recommended_order > 0)
                                                <span class="px-2 py-0.5 rounded bg-red-100 text-red-800 font-semibold">{{ $fmt($prediction->recommended_order) }} {{ $unit }}</span>
                                            @else
                                                <span class="text-green-700 font-semibold">Stok cukup</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Riwayat --}}
            <div class="bg-white shadow-sm sm:rounded-lg">
                <div class="p-6 overflow-x-auto">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <h3 class="text-lg font-semibold text-gray-900">Riwayat Prediksi</h3>
                        <form method="GET" action="{{ route('predictions.index') }}" class="flex items-center gap-2">
                            <select name="filter_material" onchange="this.form.submit()"
                                    class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">Semua bahan</option>
                                @foreach ($materials as $material)
                                    <option value="{{ $material->id }}" @selected((string) $filterMaterial === (string) $material->id)>{{ $material->name }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <table class="w-full text-sm text-left text-gray-600">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                            <tr>
                                <th class="px-4 py-2">Dibuat</th>
                                <th class="px-4 py-2">Tanggal target</th>
                                <th class="px-4 py-2">Bahan</th>
                                <th class="px-4 py-2 text-right">X1</th>
                                <th class="px-4 py-2 text-right">X2</th>
                                <th class="px-4 py-2 text-right">Kebutuhan</th>
                                <th class="px-4 py-2 text-right">Stok saat itu</th>
                                <th class="px-4 py-2 text-right">Rekomendasi</th>
                                <th class="px-4 py-2">Model</th>
                                <th class="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($history as $prediction)
                                @php $unit = $prediction->material->unit ?? ''; @endphp
                                <tr class="border-b hover:bg-gray-50">
                                    <td class="px-4 py-2 whitespace-nowrap">{{ $prediction->created_at->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap font-medium text-indigo-700">{{ $prediction->target_date }}</td>
                                    <td class="px-4 py-2 font-medium text-gray-900">{{ $prediction->material->name ?? '—' }}</td>
                                    <td class="px-4 py-2 text-right">{{ $fmt($prediction->input_values[0] ?? null) }}</td>
                                    <td class="px-4 py-2 text-right">{{ $fmt($prediction->input_values[1] ?? null) }}</td>
                                    <td class="px-4 py-2 text-right font-semibold text-gray-900">{{ $fmt($prediction->predicted_quantity) }} {{ $unit }}</td>
                                    <td class="px-4 py-2 text-right">{{ $prediction->current_stock !== null ? $fmt($prediction->current_stock).' '.$unit : '—' }}</td>
                                    <td class="px-4 py-2 text-right">{{ $prediction->recommended_order !== null ? $fmt($prediction->recommended_order).' '.$unit : '—' }}</td>
                                    <td class="px-4 py-2">
                                        @if ($prediction->regressionModel)
                                            <a href="{{ route('regression.show', $prediction->regressionModel) }}" class="text-indigo-600 hover:text-indigo-900">#{{ $prediction->regression_model_id }}</a>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        <form method="POST" action="{{ route('predictions.destroy', $prediction) }}" onsubmit="return confirm('Hapus riwayat prediksi ini?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-900 text-xs">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="px-4 py-6 text-center text-gray-500">Belum ada riwayat prediksi.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="mt-4">{{ $history->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
