@php
    $fmt = fn ($value, $decimals = 4) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Model Regresi Linear Berganda
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('training_errors'))
                <div class="bg-amber-50 border border-amber-300 text-amber-800 px-4 py-3 rounded">
                    <p class="font-semibold">Beberapa bahan gagal dilatih:</p>
                    <ul class="mt-1 list-disc pl-5 text-sm">
                        @foreach (session('training_errors') as $material => $message)
                            <li><strong>{{ $material }}</strong>: {{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Form training --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900">Proses Training</h3>
                <p class="mt-1 text-sm text-gray-600">
                    Membentuk persamaan <span class="font-mono">Y = b0 + b1X1 + b2X2</span> dari data historis, dengan
                    <strong>Y</strong> = pemakaian bahan per hari, <strong>X1</strong> = jumlah porsi terjual, dan
                    <strong>X2</strong> = jumlah pelanggan. Koefisien dihitung dengan metode OLS: b = (XᵀX)⁻¹XᵀY.
                </p>

                <form method="POST" action="{{ route('regression.store') }}" class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    @csrf
                    <div class="md:col-span-2">
                        <label for="material_id" class="block text-sm font-medium text-gray-700">Bahan baku</label>
                        <select name="material_id" id="material_id" required
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option value="all" @selected(old('material_id') === 'all')>Semua bahan</option>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}" @selected(old('material_id') == $material->id)>
                                    {{ $material->name }} — {{ $sampleCounts[$material->id] ?? 0 }} hari data
                                </option>
                            @endforeach
                        </select>
                        @error('material_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="start_date" class="block text-sm font-medium text-gray-700">Dari tanggal <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <input type="date" name="start_date" id="start_date" value="{{ old('start_date') }}"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        @error('start_date')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="end_date" class="block text-sm font-medium text-gray-700">Sampai tanggal <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <input type="date" name="end_date" id="end_date" value="{{ old('end_date') }}"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        @error('end_date')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="md:col-span-4">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded text-sm">
                            Proses Training
                        </button>
                        <span class="ml-3 text-xs text-gray-500">Model hasil training otomatis menjadi model aktif untuk prediksi bahan tersebut.</span>
                    </div>
                </form>
            </div>

            {{-- Model aktif per bahan --}}
            <div class="bg-white shadow-sm sm:rounded-lg">
                <div class="p-6 overflow-x-auto">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Model Aktif per Bahan</h3>
                    <table class="w-full text-sm text-left text-gray-600">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                            <tr>
                                <th class="px-4 py-3">Bahan</th>
                                <th class="px-4 py-3 text-right">Data</th>
                                <th class="px-4 py-3">Persamaan</th>
                                <th class="px-4 py-3 text-right">R²</th>
                                <th class="px-4 py-3 text-right">MAPE</th>
                                <th class="px-4 py-3">Akurasi</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($materials as $material)
                                @php $active = $material->activeRegressionModel; @endphp
                                <tr class="border-b hover:bg-gray-50">
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $material->name }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ $sampleCounts[$material->id] ?? 0 }} hari</td>
                                    @if ($active)
                                        <td class="px-4 py-3 font-mono text-xs">{{ $active->equation(4) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $fmt($active->r_squared) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $fmt($active->mape, 2) }}%</td>
                                        <td class="px-4 py-3">{{ $active->mapeCategory() ?? '—' }}</td>
                                        <td class="px-4 py-3 text-right">
                                            <a href="{{ route('regression.show', $active) }}" class="text-indigo-600 hover:text-indigo-900">Detail</a>
                                        </td>
                                    @else
                                        <td colspan="5" class="px-4 py-3 text-gray-400 italic">Belum ada model. Jalankan training.</td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-6 text-center text-gray-500">Belum ada bahan baku.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Riwayat training --}}
            <div class="bg-white shadow-sm sm:rounded-lg">
                <div class="p-6 overflow-x-auto">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Riwayat Training</h3>
                    <table class="w-full text-sm text-left text-gray-600">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                            <tr>
                                <th class="px-4 py-3">#</th>
                                <th class="px-4 py-3">Bahan</th>
                                <th class="px-4 py-3">Periode data</th>
                                <th class="px-4 py-3 text-right">n</th>
                                <th class="px-4 py-3 text-right">R²</th>
                                <th class="px-4 py-3 text-right">MAPE</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Waktu</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($models as $model)
                                <tr class="border-b hover:bg-gray-50">
                                    <td class="px-4 py-3 text-gray-400">{{ $model->id }}</td>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $model->material->name }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $model->data_start_date?->format('Y-m-d') }} – {{ $model->data_end_date?->format('Y-m-d') }}</td>
                                    <td class="px-4 py-3 text-right">{{ $model->sample_size }}</td>
                                    <td class="px-4 py-3 text-right">{{ $fmt($model->r_squared) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $fmt($model->mape, 2) }}%</td>
                                    <td class="px-4 py-3">
                                        @if ($model->is_active)
                                            <span class="px-2 py-0.5 rounded text-xs font-semibold bg-green-100 text-green-800">Aktif</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $model->created_at->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap space-x-3">
                                        <a href="{{ route('regression.show', $model) }}" class="text-indigo-600 hover:text-indigo-900">Detail</a>
                                        @unless ($model->is_active)
                                            <form method="POST" action="{{ route('regression.activate', $model) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-green-700 hover:text-green-900">Aktifkan</button>
                                            </form>
                                        @endunless
                                        <form method="POST" action="{{ route('regression.destroy', $model) }}" class="inline"
                                              onsubmit="return confirm('Hapus model #{{ $model->id }}? Riwayat prediksi yang memakai model ini tetap disimpan.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-900">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-4 py-6 text-center text-gray-500">Belum ada model yang dilatih.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="mt-4">{{ $models->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
