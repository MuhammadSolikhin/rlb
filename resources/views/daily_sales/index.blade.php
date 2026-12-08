<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Daily Sales') }}
            </h2>
            <a href="{{ route('daily-sales.create') }}" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded text-sm transition-colors">
                Record Daily Sale
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if(session('success'))
                <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                    <span class="block sm:inline">{{ session('success') }}</span>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 overflow-x-auto">
                    <table class="w-full text-sm text-left text-gray-500">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                            <tr>
                                <th scope="col" class="px-6 py-3">ID</th>
                                <th scope="col" class="px-6 py-3">Date</th>
                                <th scope="col" class="px-6 py-3">Portions (X1)</th>
                                <th scope="col" class="px-6 py-3">Customers (X2)</th>
                                <th scope="col" class="px-6 py-3">Total Sales (Rp)</th>
                                <th scope="col" class="px-6 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($dailySales as $sale)
                                <tr class="bg-white border-b hover:bg-gray-50">
                                    <td class="px-6 py-4">{{ $sale->id }}</td>
                                    <td class="px-6 py-4 font-medium text-gray-900">{{ $sale->date }}</td>
                                    <td class="px-6 py-4">{{ number_format($sale->total_portions) }}</td>
                                    <td class="px-6 py-4">{{ number_format($sale->total_customers) }}</td>
                                    <td class="px-6 py-4">{{ $sale->total_sales !== null ? number_format((float) $sale->total_sales, 2) : '—' }}</td>
                                    <td class="px-6 py-4 text-right">
                                        <a href="{{ route('daily-sales.edit', $sale) }}" class="text-indigo-600 hover:text-indigo-900 mr-3">Edit</a>
                                        <form action="{{ route('daily-sales.destroy', $sale) }}" method="POST" class="inline-block" onsubmit="return confirm('Are you sure you want to delete this record?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-900">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-4 text-center text-gray-500">No daily sales records found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    
                    <div class="mt-4">
                        {{ $dailySales->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
