<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Impor Data Historis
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

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {{-- Langkah 1: template --}}
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold text-gray-900">1. Unduh template</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Satu baris berisi data satu hari. Kolom bahan dibuat otomatis dari daftar bahan di sistem.
                    </p>

                    <dl class="mt-4 text-sm divide-y divide-gray-100 border border-gray-100 rounded">
                        <div class="flex justify-between px-3 py-2">
                            <dt class="font-medium text-gray-700">{{ $standardHeaders['date'] }}</dt>
                            <dd class="text-gray-500">YYYY-MM-DD atau DD/MM/YYYY</dd>
                        </div>
                        <div class="flex justify-between px-3 py-2">
                            <dt class="font-medium text-gray-700">{{ $standardHeaders['total_portions'] }}</dt>
                            <dd class="text-gray-500">bilangan bulat, wajib</dd>
                        </div>
                        <div class="flex justify-between px-3 py-2">
                            <dt class="font-medium text-gray-700">{{ $standardHeaders['total_customers'] }}</dt>
                            <dd class="text-gray-500">bilangan bulat, wajib</dd>
                        </div>
                        <div class="flex justify-between px-3 py-2">
                            <dt class="font-medium text-gray-700">{{ $standardHeaders['total_sales'] }}</dt>
                            <dd class="text-gray-500">opsional</dd>
                        </div>
                        <div class="flex justify-between px-3 py-2">
                            <dt class="font-medium text-gray-700">Kolom bahan (Y)</dt>
                            <dd class="text-gray-500">{{ $materials->count() }} bahan, pemakaian per hari</dd>
                        </div>
                    </dl>

                    @if ($materials->isEmpty())
                        <p class="mt-4 text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded px-3 py-2">
                            Belum ada bahan baku. Tambahkan bahan di menu Materials terlebih dahulu agar kolom bahan muncul di template.
                        </p>
                    @endif

                    <a href="{{ route('imports.template') }}"
                       class="mt-4 inline-flex items-center gap-2 bg-green-700 hover:bg-green-800 text-white font-semibold py-2 px-4 rounded text-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4"/></svg>
                        Unduh Template (.xlsx)
                    </a>
                </div>

                {{-- Langkah 2: upload --}}
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold text-gray-900">2. Unggah file</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Format .xlsx, .xls, atau .csv, maksimal 5 MB. Data akan diperiksa dan ditampilkan dulu sebelum disimpan.
                    </p>

                    <form method="POST" action="{{ route('imports.upload') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                        @csrf
                        <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                               class="block w-full text-sm text-gray-700 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-gray-300 rounded">
                        @error('file')
                            <p class="text-sm text-red-600">{{ $message }}</p>
                        @enderror

                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded text-sm">
                            Periksa Data
                        </button>
                    </form>
                </div>
            </div>

            {{-- Riwayat impor --}}
            <div class="bg-white shadow-sm sm:rounded-lg">
                <div class="p-6 overflow-x-auto">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Riwayat Impor</h3>
                    <table class="w-full text-sm text-left text-gray-500">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                            <tr>
                                <th class="px-4 py-3">Waktu</th>
                                <th class="px-4 py-3">File</th>
                                <th class="px-4 py-3">Oleh</th>
                                <th class="px-4 py-3 text-right">Disimpan</th>
                                <th class="px-4 py-3 text-right">Dilewati</th>
                                <th class="px-4 py-3 text-right">Gagal</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($batches as $batch)
                                <tr class="border-b hover:bg-gray-50 align-top">
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $batch->created_at->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3 font-medium text-gray-900">
                                        {{ $batch->original_filename }}
                                        @if (! empty($batch->errors))
                                            <details class="mt-1 font-normal text-xs text-red-700">
                                                <summary class="cursor-pointer">{{ count($batch->errors) }} baris gagal</summary>
                                                <ul class="mt-1 list-disc pl-4 space-y-0.5">
                                                    @foreach ($batch->errors as $error)
                                                        <li>{{ $error }}</li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">{{ $batch->user->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $batch->imported_rows }}</td>
                                    <td class="px-4 py-3 text-right">{{ $batch->skipped_rows }}</td>
                                    <td class="px-4 py-3 text-right">{{ $batch->failed_rows }}</td>
                                    <td class="px-4 py-3">
                                        @php
                                            $badge = [
                                                'completed' => ['Selesai', 'bg-green-100 text-green-800'],
                                                'rolled_back' => ['Dibatalkan', 'bg-gray-200 text-gray-700'],
                                                'failed' => ['Gagal', 'bg-red-100 text-red-800'],
                                                'pending' => ['Diproses', 'bg-yellow-100 text-yellow-800'],
                                            ][$batch->status] ?? [$batch->status, 'bg-gray-100 text-gray-700'];
                                        @endphp
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $badge[1] }}">{{ $badge[0] }}</span>
                                        @if ($batch->mode === 'overwrite')
                                            <span class="block mt-1 text-xs text-gray-400">mode timpa</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($batch->canBeRolledBack())
                                            <form method="POST" action="{{ route('imports.destroy', $batch) }}"
                                                  onsubmit="return confirm('Batalkan impor ini? Semua data penjualan dan pemakaian bahan dari file ini akan dihapus.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-600 hover:text-red-900">Batalkan</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-4 py-6 text-center text-gray-500">Belum ada riwayat impor.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="mt-4">{{ $batches->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
