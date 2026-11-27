<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $category = $request->query('category');
        $month    = $request->query('month', now()->format('Y-m'));
        $search   = $request->query('search');

        [$year, $mon] = explode('-', $month);

        $query = Expense::with('recordedBy')
            ->whereYear('expense_date', $year)
            ->whereMonth('expense_date', $mon)
            ->latest('expense_date');

        if ($category && $category !== 'all') {
            $query->where('category', $category);
        }
        if ($search) {
            $query->where('title', 'like', "%{$search}%");
        }

        $expenses = $query->paginate(20)->withQueryString();

        // Category breakdown for the selected month
        $breakdown = Expense::whereYear('expense_date', $year)
            ->whereMonth('expense_date', $mon)
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        return Inertia::render('Finance/Expenses', [
            'expenses'   => $expenses,
            'categories' => Expense::$categories,
            'breakdown'  => $breakdown,
            'monthTotal' => $breakdown->sum(),
            'filters'    => ['category' => $category ?? 'all', 'month' => $month, 'search' => $search ?? ''],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title'        => 'required|string|max:200',
            'description'  => 'nullable|string',
            'amount'       => 'required|numeric|min:0.01',
            'category'     => 'required|in:' . implode(',', array_keys(Expense::$categories)),
            'expense_date' => 'required|date',
            'receipt_ref'  => 'nullable|string|max:100',
        ]);

        $data['tenant_id']   = 1;
        $data['recorded_by'] = auth()->id();
        Expense::create($data);

        return back()->with('success', 'Expense recorded.');
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate([
            'title'        => 'sometimes|string|max:200',
            'amount'       => 'sometimes|numeric|min:0.01',
            'category'     => 'sometimes|in:' . implode(',', array_keys(Expense::$categories)),
            'expense_date' => 'sometimes|date',
            'receipt_ref'  => 'nullable|string|max:100',
            'description'  => 'nullable|string',
        ]);

        $expense->update($data);
        return back()->with('success', 'Expense updated.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();
        return back()->with('success', 'Expense deleted.');
    }
}
