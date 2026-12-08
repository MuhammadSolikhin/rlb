@php
    $validRows = $preview->validRows();
    $invalidRows = $preview->invalidRows();
    $existingCount = $preview->existingCount();
    $formatNumber = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Preview Impor: {{ $preview->filename }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('error'))
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Ringkasan --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">Total baris</p>
                    <p class="text-2xl font-bold text-gray-900">{{ count($preview->rows) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">Baris valid</p>
                    <p class="text-2xl font-bold text-green-700">{{ count($validRows) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">Baris error</p>
                    <p class="text-2xl font-bold {{ count($invalidRows) ? 'text-red-600' : 'text-gray-900' }}">{{ count($invalidRows) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-4">
                    <p class="text-sm text-gray-500">Tanggal sudah ada</p>
                    <p class="text-2xl font-bold {{ $existingCount ? 'text-amber-600' : 'text-gray-900' }}">{{ $existingCount }}</p>
                </div>
            </div>

            {{-- Kesalahan tingkat file --}}
            @if ($preview->fatalErrors !== [])
                <div class="bg-red-50 border border-red-300 text-red-800 rounded-lg p-4">
                    <p class="font-semibold">File tidak dapat diimpor:</p>
                    <ul class="mt-2 list-disc pl-5 text-sm space-y-1">
                        @foreach ($preview->fatalErrors as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($preview->warnings !== [])
                <div class="bg-amber-50 border border-amber-300 text-amber-800 rounded-lg p-4">
                    <p class="font-semibold">Peringatan:</p>
                    <ul class="mt-2 list-disc pl-5 text-sm space-y-1">
                        @foreach ($preview->warnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Konfirmasi --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                @if ($preview->canImport())
                    <form method="POST" action="{{ route('imports.store', $token) }}" class="space-y-4">
                        @csrf

                        @if ($existingCount > 0)
                            <fieldset class="space-y-2">
                                <legend class="text-sm font-medium text-gray-900">
                                    {{ $existingCount }} tanggal di file sudah ada di database. Apa yang harus dilakukan?
                                </legend>
                                <label class="flex items-start gap-2 text-sm text-gray-700">
                                    <input type="radio" name="mode" value="skip" checked class="mt-0.5">
                                    <span><strong>Lewati</strong> tanggal yang sudah ada (data lama tetap dipakai).</span>
                                </label>
                                <label class="flex items-start gap-2 text-sm text-gray-700">
                                    <input type="radio" name="mode" value="overwrite" class="mt-0.5">
                                    <span><strong>Timpa</strong> dengan data dari file. Data lama untuk tanggal tersebut tidak dapat dikembalikan, termasuk bila impor ini dibatalkan nanti.</span>
                                </label>
                            </fieldset>
                        @else
                            <input type="hidden" name="mode" value="skip">
                        @endif

                        <p class="text-sm text-gray-600">
                            @if (count($invalidRows) > 0)
                                {{ count($invalidRows) }} baris error akan diabaikan. Perbaiki di file lalu unggah ulang bila ingin ikut disimpan.
                            @else
                                Semua baris valid.
                            @endif
                        </p>

                        <div class="flex items-center gap-3">
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded text-sm">
                                Simpan {{ count($validRows) }} Baris Valid
                            </button>
                        </div>
                    </form>
                @else
                    <p class="text-sm text-gray-700">Tidak ada baris valid yang dapat disimpan. Perbaiki file lalu unggah ulang.</p>
                @endif

                <form method="POST" action="{{ route('imports.cancel', $token) }}" class="mt-3">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-gray-600 hover:text-gray-900 underline">Batal & kembali</button>
                </form>
            </div>

            {{-- Tabel data --}}
            @if ($preview->rows !== [])
                <div class="bg-white shadow-sm sm:rounded-lg">
                    <div class="p-6 overflow-x-auto">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Isi File</h3>
                        <table class="w-full text-sm text-left text-gray-600">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                                <tr>
                                    <th class="px-3 py-2">Baris</th>
                                    <th class="px-3 py-2">Tanggal</th>
                                    <th class="px-3 py-2 text-right">Porsi (X1)</th>
                                    <th class="px-3 py-2 text-right">Pelanggan (X2)</th>
                                    @foreach ($preview->materials as $material)
                                        <th class="px-3 py-2 text-right whitespace-nowrap">{{ $material['name'] }}<br><span class="normal-case font-normal text-gray-400">{{ $material['unit'] }}</span></th>
                                    @endforeach
                                    <th class="px-3 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview->rows as $row)
                                    @php $hasError = $row['errors'] !== []; @endphp
                                    <tr class="border-b align-top {{ $hasError ? 'bg-red-50' : ($row['exists'] ? 'bg-amber-50' : '') }}">
                                        <td class="px-3 py-2 text-gray-400">{{ $row['row'] }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900">{{ $row['date'] ?? '—' }}</td>
                                        <td class="px-3 py-2 text-right">{{ $row['total_portions'] ?? '—' }}</td>
                                        <td class="px-3 py-2 text-right">{{ $row['total_customers'] ?? '—' }}</td>
                                        @foreach ($preview->materials as $material)
                                            <td class="px-3 py-2 text-right">{{ $formatNumber($row['usages'][$material['id']] ?? null) }}</td>
                                        @endforeach
                                        <td class="px-3 py-2 text-xs min-w-56">
                                            @if ($hasError)
                                                <ul class="text-red-700 space-y-0.5">
                                                    @foreach ($row['errors'] as $error)
                                                        <li>{{ $error }}</li>
                                                    @endforeach
                                                </ul>
                                            @elseif ($row['exists'])
                                                <span class="text-amber-700 font-semibold">Tanggal sudah ada</span>
                                            @else
                                                <span class="text-green-700 font-semibold">OK</span>
                                            @endif
                                            @foreach ($row['warnings'] as $warning)
                                                <p class="text-amber-700 mt-0.5">{{ $warning }}</p>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
