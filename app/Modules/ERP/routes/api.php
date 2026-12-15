<?php

use App\Modules\ERP\Http\Controllers\Api\InsightController;
use App\Modules\ERP\Http\Controllers\Api\ResourceController;
use App\Modules\ERP\Http\Controllers\Api\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::get('catalog', [ResourceController::class, 'catalog'])->name('catalog');
Route::get('meta/{resource}', [ResourceController::class, 'meta'])->name('meta');
Route::get('lookups/{resource}', [ResourceController::class, 'lookup'])->name('lookups');

// Document workflow actions (registered before the generic resource routes).
Route::post('grns/{id}/submit', [WorkflowController::class, 'grnSubmit'])->whereNumber('id')->name('grns.submit');
Route::post('grns/{id}/accept', [WorkflowController::class, 'grnAccept'])->whereNumber('id')->name('grns.accept');
Route::post('sales-orders/{id}/confirm', [WorkflowController::class, 'salesOrderConfirm'])->whereNumber('id')->name('sales-orders.confirm');
Route::post('sales-orders/{id}/override-credit', [WorkflowController::class, 'salesOrderOverrideCredit'])->whereNumber('id')->name('sales-orders.override-credit');
Route::post('dispatches/{id}/load', [WorkflowController::class, 'dispatchLoad'])->whereNumber('id')->name('dispatches.load');
Route::post('dispatches/{id}/unload', [WorkflowController::class, 'dispatchUnload'])->whereNumber('id')->name('dispatches.unload');
Route::post('dispatches/{id}/invoice', [WorkflowController::class, 'dispatchInvoice'])->whereNumber('id')->name('dispatches.invoice');
Route::post('dispatches/{id}/deliver', [WorkflowController::class, 'dispatchDeliver'])->whereNumber('id')->name('dispatches.deliver');
Route::post('invoices/{id}/einvoice', [WorkflowController::class, 'invoiceEinvoice'])->whereNumber('id')->name('invoices.einvoice');
Route::post('qc-inspections/{id}/decide', [WorkflowController::class, 'qcDecide'])->whereNumber('id')->name('qc-inspections.decide');
Route::post('reprocess-jobs/{id}/complete', [WorkflowController::class, 'reprocessComplete'])->whereNumber('id')->name('reprocess-jobs.complete');
Route::post('pm-schedules/{id}/complete', [WorkflowController::class, 'pmComplete'])->whereNumber('id')->name('pm-schedules.complete');
Route::post('breakdowns/{id}/close', [WorkflowController::class, 'breakdownClose'])->whereNumber('id')->name('breakdowns.close');

// Shop-floor production entries have nested inputs/outputs, so they use their own endpoints (list and cancel use the generic routes).
Route::post('production-entries', [WorkflowController::class, 'productionStore'])->name('production-entries.store');
Route::get('production-entries/{id}/detail', [WorkflowController::class, 'productionShow'])->whereNumber('id')->name('production-entries.detail');
Route::put('production-entries/{id}', [WorkflowController::class, 'productionUpdate'])->whereNumber('id')->name('production-entries.update');
Route::post('production-entries/{id}/submit', [WorkflowController::class, 'productionSubmit'])->whereNumber('id')->name('production-entries.submit');
Route::post('production-entries/{id}/verify', [WorkflowController::class, 'productionVerify'])->whereNumber('id')->name('production-entries.verify');

Route::post('planning/calculate', [InsightController::class, 'calculate'])->name('planning.calculate');
Route::get('planning/requirements/{salesOrder}', [InsightController::class, 'requirements'])->whereNumber('salesOrder')->name('planning.requirements');
Route::post('planning/generate-work-orders', [InsightController::class, 'generateWorkOrders'])->name('planning.generate-work-orders');
Route::post('planning/generate-indent', [InsightController::class, 'generateIndent'])->name('planning.generate-indent');

Route::get('costing/standard/{spec}', [InsightController::class, 'standardCost'])->whereNumber('spec')->name('costing.standard');
Route::post('costing/quote', [InsightController::class, 'quote'])->name('costing.quote');
Route::post('costing/simulate', [InsightController::class, 'simulate'])->name('costing.simulate');

Route::get('stock/summary', [InsightController::class, 'stockSummary'])->name('stock.summary');
Route::post('stock/adjust', [InsightController::class, 'stockAdjust'])->name('stock.adjust');
Route::post('stock/transfer', [InsightController::class, 'stockTransfer'])->name('stock.transfer');

Route::get('traceability/backward', [InsightController::class, 'traceBackward'])->name('traceability.backward');
Route::get('traceability/forward/{lot}', [InsightController::class, 'traceForward'])->whereNumber('lot')->name('traceability.forward');

Route::get('dashboard', [InsightController::class, 'dashboard'])->name('dashboard');
Route::get('reports/receivables-ageing', [InsightController::class, 'receivablesAgeing'])->name('reports.receivables-ageing');
Route::get('reports/material-balance', [InsightController::class, 'materialBalance'])->name('reports.material-balance');

// Generic catalog-driven resources.
Route::get('resources/{resource}', [ResourceController::class, 'index'])->name('resources.index');
Route::post('resources/{resource}', [ResourceController::class, 'store'])->name('resources.store');
Route::get('resources/{resource}/{id}', [ResourceController::class, 'show'])->whereNumber('id')->name('resources.show');
Route::put('resources/{resource}/{id}', [ResourceController::class, 'update'])->whereNumber('id')->name('resources.update');
Route::delete('resources/{resource}/{id}', [ResourceController::class, 'destroy'])->whereNumber('id')->name('resources.destroy');
Route::post('resources/{resource}/{id}/transition', [ResourceController::class, 'transition'])->whereNumber('id')->name('resources.transition');
Route::post('resources/{resource}/{id}/cancel', [ResourceController::class, 'cancel'])->whereNumber('id')->name('resources.cancel');
