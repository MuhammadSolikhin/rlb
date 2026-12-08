<?php

namespace App\Http\Controllers;

use App\Models\DailySale;
use App\Http\Requests\StoreDailySaleRequest;
use App\Http\Requests\UpdateDailySaleRequest;

class DailySaleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $dailySales = DailySale::latest('date')->paginate(10);
        return view('daily_sales.index', compact('dailySales'));
    }

    public function create()
    {
        return view('daily_sales.create');
    }

    public function store(StoreDailySaleRequest $request)
    {
        DailySale::create($request->validated());
        return redirect()->route('daily-sales.index')->with('success', 'Daily Sale recorded successfully.');
    }

    public function edit(DailySale $dailySale)
    {
        return view('daily_sales.edit', compact('dailySale'));
    }

    public function update(UpdateDailySaleRequest $request, DailySale $dailySale)
    {
        $dailySale->update($request->validated());
        return redirect()->route('daily-sales.index')->with('success', 'Daily Sale updated successfully.');
    }

    public function destroy(DailySale $dailySale)
    {
        $dailySale->delete();
        return redirect()->route('daily-sales.index')->with('success', 'Daily Sale deleted successfully.');
    }
}
