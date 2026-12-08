<?php

namespace App\Http\Controllers;

use App\Models\InventoryLog;
use App\Http\Requests\StoreInventoryLogRequest;
use App\Http\Requests\UpdateInventoryLogRequest;

class InventoryLogController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $inventoryLogs = InventoryLog::with('material')->latest('date')->paginate(10);
        return view('inventory_logs.index', compact('inventoryLogs'));
    }

    public function create()
    {
        $materials = \App\Models\Material::all();
        return view('inventory_logs.create', compact('materials'));
    }

    public function store(StoreInventoryLogRequest $request)
    {
        InventoryLog::create($request->validated());
        return redirect()->route('inventory-logs.index')->with('success', 'Inventory Log recorded successfully.');
    }

    public function edit(InventoryLog $inventoryLog)
    {
        $materials = \App\Models\Material::all();
        return view('inventory_logs.edit', compact('inventoryLog', 'materials'));
    }

    public function update(UpdateInventoryLogRequest $request, InventoryLog $inventoryLog)
    {
        $inventoryLog->update($request->validated());
        return redirect()->route('inventory-logs.index')->with('success', 'Inventory Log updated successfully.');
    }

    public function destroy(InventoryLog $inventoryLog)
    {
        $inventoryLog->delete();
        return redirect()->route('inventory-logs.index')->with('success', 'Inventory Log deleted successfully.');
    }
}
