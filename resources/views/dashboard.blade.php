<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard & Analytics') }}
        </h2>
    </x-slot>

    <!-- Load Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            
            <!-- 1. SUMMARY CARDS -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                
                <!-- Today's Sales -->
                <div class="bg-white overflow-hidden shadow-sm rounded-xl p-6 border border-gray-100 flex flex-col justify-between hover:shadow-md transition-shadow">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-500">Today's Sales</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1">Rp {{ number_format($todaySales, 0, ',', '.') }}</p>
                        </div>
                        <div class="p-3 bg-blue-50 text-blue-600 rounded-full">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                    </div>
                </div>

                <!-- Today's Customers -->
                <div class="bg-white overflow-hidden shadow-sm rounded-xl p-6 border border-gray-100 flex flex-col justify-between hover:shadow-md transition-shadow">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-500">Today's Customers</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($todayCustomers) }}</p>
                        </div>
                        <div class="p-3 bg-indigo-50 text-indigo-600 rounded-full">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                        </div>
                    </div>
                </div>

                <!-- Critical Stock Alerts -->
                <div class="bg-white overflow-hidden shadow-sm rounded-xl p-6 border border-gray-100 flex flex-col justify-between hover:shadow-md transition-shadow">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-500">Low Stock Alerts</p>
                            <p class="text-2xl font-bold {{ $criticalStockCount > 0 ? 'text-red-600' : 'text-gray-900' }} mt-1">
                                {{ $criticalStockCount }}
                            </p>
                        </div>
                        <div class="p-3 {{ $criticalStockCount > 0 ? 'bg-red-50 text-red-600' : 'bg-gray-50 text-gray-600' }} rounded-full">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        </div>
                    </div>
                </div>

                <!-- Today's Inventory Transactions -->
                <div class="bg-white overflow-hidden shadow-sm rounded-xl p-6 border border-gray-100 flex flex-col justify-between hover:shadow-md transition-shadow">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-500">Transactions Today</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $todayTransactions }}</p>
                        </div>
                        <div class="p-3 bg-green-50 text-green-600 rounded-full">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                        </div>
                    </div>
                </div>

            </div>

            <!-- 2. QUICK ACTIONS -->
            <div class="flex flex-wrap gap-4 mt-2">
                <a href="{{ route('daily-sales.create') }}" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-bold rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition-colors">
                    <svg class="w-5 h-5 mr-2 -ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                    Input Penjualan Hari Ini
                </a>
                
                <a href="{{ route('inventory-logs.create') }}" class="inline-flex items-center justify-center px-4 py-2 border border-gray-300 text-sm font-bold rounded-lg text-gray-700 bg-white hover:bg-gray-50 shadow-sm transition-colors">
                    <svg class="w-5 h-5 mr-2 -ml-1 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path></svg>
                    Input Barang Masuk/Keluar
                </a>

                <a href="{{ route('predictions.index') }}" class="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-bold rounded-lg text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition-colors ml-auto">
                    <svg class="w-5 h-5 mr-2 -ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                    Jalankan Prediksi
                </a>
            </div>

            <!-- 3. PREDICTION VS ACTUAL CHART -->
            <div class="bg-white overflow-hidden shadow-sm rounded-xl border border-gray-100">
                <div class="p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Pemakaian Aktual vs Prediksi Model</h3>
                            @if ($chartMaterial)
                                <p class="text-sm text-gray-500">
                                    {{ $chartMaterial->name }}, {{ count($chartData['labels']) }} hari data terakhir —
                                    model aktif #{{ $chartMaterial->activeRegressionModel->id }}
                                    (MAPE {{ number_format($chartMaterial->activeRegressionModel->mape ?? 0, 2, ',', '.') }}%)
                                </p>
                            @endif
                        </div>
                        @if ($chartMaterials->count() > 1)
                            <form method="GET" action="{{ route('dashboard') }}">
                                <select name="chart_material" onchange="this.form.submit()"
                                        class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @foreach ($chartMaterials as $material)
                                        <option value="{{ $material->id }}" @selected($chartMaterial->id === $material->id)>{{ $material->name }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @endif
                    </div>
                    @if ($chartData && count($chartData['labels']) > 0)
                        <div class="relative w-full h-[300px]">
                            <canvas id="predictionChart"></canvas>
                        </div>
                    @else
                        <p class="py-10 text-center text-gray-500">
                            Belum ada model regresi aktif. Lakukan training di
                            <a href="{{ route('regression.index') }}" class="text-indigo-600 underline">menu Model Regresi</a>.
                        </p>
                    @endif
                </div>
            </div>

            <!-- TABLES SECTION -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                
                <!-- 4. LOW STOCK ALERTS -->
                <div class="bg-white overflow-hidden shadow-sm rounded-xl border border-gray-100">
                    <div class="p-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-bold text-gray-900">Low Stock Alerts</h3>
                            <a href="{{ route('materials.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">View All</a>
                        </div>
                        
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left">
                                <thead class="text-xs text-gray-500 uppercase bg-gray-50 rounded-t-lg">
                                    <tr>
                                        <th class="px-4 py-3 rounded-tl-lg">Material</th>
                                        <th class="px-4 py-3">Current / Min. Stock</th>
                                        <th class="px-4 py-3 text-right rounded-tr-lg">Recommended Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($lowStockAlerts as $material)
                                        <tr class="border-b last:border-0 hover:bg-gray-50 transition-colors">
                                            <td class="px-4 py-3 font-medium text-gray-900">{{ $material->name }}</td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    {{ number_format($material->currentStock(), 2) }} {{ $material->unit }}
                                                </span>
                                                <span class="text-xs text-gray-400">/ {{ number_format((float) $material->min_stock, 2) }}</span>
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <a href="{{ route('predictions.index', ['material_id' => $material->id]) }}" class="text-indigo-600 hover:text-indigo-900 font-medium text-xs border border-indigo-200 px-2 py-1 rounded">
                                                    Predict Needs
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="px-4 py-8 text-center text-gray-500">
                                                All stock levels are healthy!
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- 5. RECENT INVENTORY ACTIVITY -->
                <div class="bg-white overflow-hidden shadow-sm rounded-xl border border-gray-100">
                    <div class="p-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-bold text-gray-900">Recent Inventory Activity</h3>
                            <a href="{{ route('inventory-logs.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">View All</a>
                        </div>

                        <div class="space-y-4">
                            @forelse($recentActivities as $activity)
                                <div class="flex items-start gap-4">
                                    <div class="flex-shrink-0 mt-1">
                                        @if($activity->type === 'in')
                                            <span class="inline-flex items-center justify-center h-8 w-8 rounded-full bg-green-100">
                                                <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12"></path></svg>
                                            </span>
                                        @else
                                            <span class="inline-flex items-center justify-center h-8 w-8 rounded-full bg-orange-100">
                                                <svg class="w-4 h-4 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6"></path></svg>
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-900">
                                            {{ ucfirst($activity->type) }}: {{ $activity->quantity }} {{ $activity->material->unit ?? '' }} {{ $activity->material->name ?? 'Unknown Material' }}
                                        </p>
                                        <p class="text-xs text-gray-500 mt-0.5">
                                            {{ \Carbon\Carbon::parse($activity->date)->format('d M Y') }} 
                                            @if($activity->notes)
                                                — <span class="italic">{{ $activity->notes }}</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center text-gray-500 py-4">No recent activity.</div>
                            @endforelse
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Chart.js Initialization -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const canvas = document.getElementById('predictionChart');
            if (!canvas) return;
            const ctx = canvas.getContext('2d');

            // Data dari DashboardController: pemakaian aktual vs Ŷ model aktif
            const chartData = @json($chartData);

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: chartData.labels,
                    datasets: [
                        {
                            label: 'Prediksi Ŷ (' + chartData.unit + ')',
                            data: chartData.predicted,
                            borderColor: 'rgb(79, 70, 229)', // Indigo-600
                            backgroundColor: 'rgba(79, 70, 229, 0.1)',
                            borderWidth: 2,
                            tension: 0.4,
                            fill: true
                        },
                        {
                            label: 'Aktual (' + chartData.unit + ')',
                            data: chartData.actual,
                            borderColor: 'rgb(16, 185, 129)', // Emerald-500
                            backgroundColor: 'transparent',
                            borderWidth: 2,
                            borderDash: [5, 5],
                            tension: 0.4,
                            pointBackgroundColor: 'rgb(16, 185, 129)'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                usePointStyle: true,
                                boxWidth: 8
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(17, 24, 39, 0.9)',
                            padding: 12,
                            titleFont: { size: 13, weight: 'bold' },
                            bodyFont: { size: 12 },
                            cornerRadius: 8
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(243, 244, 246, 1)', // Gray-100
                                drawBorder: false
                            },
                            ticks: {
                                color: 'rgba(107, 114, 128, 1)' // Gray-500
                            }
                        },
                        x: {
                            grid: {
                                display: false,
                                drawBorder: false
                            },
                            ticks: {
                                color: 'rgba(107, 114, 128, 1)' // Gray-500
                            }
                        }
                    }
                }
            });
        });
    </script>
</x-app-layout>
