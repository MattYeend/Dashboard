<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExpenseStatusRequest;
use App\Http\Requests\UpdateExpenseStatusRequest;
use App\Models\ExpenseStatus;

class ExpenseStatusController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreExpenseStatusRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(ExpenseStatus $expenseStatus)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ExpenseStatus $expenseStatus)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateExpenseStatusRequest $request, ExpenseStatus $expenseStatus)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ExpenseStatus $expenseStatus)
    {
        //
    }
}
