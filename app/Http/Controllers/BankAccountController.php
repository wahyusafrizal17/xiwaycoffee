<?php

namespace App\Http\Controllers;

use App\Enums\BankAccountKind;
use App\Enums\BankMovementType;
use App\Models\BankMovement;
use App\Services\BankAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BankAccountController extends Controller
{
    public function __construct(protected BankAccountService $bank) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);

        $outletId = (int) current_outlet_id();
        $kind = BankAccountKind::tryFrom($request->string('akun')->toString()) ?? BankAccountKind::Main;

        $accounts = collect(BankAccountKind::cases())->map(fn (BankAccountKind $k) => [
            'kind' => $k,
            'account' => $this->bank->accountFor($outletId, $k),
            'balance' => $this->bank->balance($outletId, $k),
        ]);
        $active = $accounts->firstWhere('kind', $kind);

        return view('bank.index', [
            'accounts' => $accounts,
            'kind' => $kind,
            'balance' => $active['balance'],
            'total' => round($accounts->sum('balance'), 2),
            'movements' => BankMovement::query()
                ->with('user')
                ->where('bank_account_id', $active['account']->id)
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    public function storeDeposit(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()->hasPermission('bop.manage') || $request->user()->hasPermission('reports.view'),
            403
        );

        $data = $request->validate([
            'occurred_on' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $this->bank->depositCash(
            (int) current_outlet_id(),
            (float) $data['amount'],
            $data['notes'] ?? null,
            $data['occurred_on'],
        );

        $redirect = $request->input('_form') === 'setoran'
            ? route('bank.deposits.create')
            : ($request->user()->hasPermission('reports.view')
                ? route('bank.index')
                : route('bank.deposits.create'));

        return redirect($redirect)->with('success', 'Setoran kas tercatat: Kas Kecil berkurang, Rekening Utama bertambah.');
    }

    public function createDeposit(Request $request): View
    {
        abort_unless(
            $request->user()->hasPermission('bop.manage') || $request->user()->hasPermission('reports.view'),
            403
        );

        $outletId = (int) current_outlet_id();
        $main = $this->bank->accountFor($outletId, BankAccountKind::Main);

        $date = $request->string('date')->toString() ?: null;
        $search = $request->string('q')->toString() ?: null;
        $user = $request->string('user')->toString() ?: null;

        $filters = [
            'date' => $date,
            'q' => $search,
            'user' => $user,
        ];

        $depositsQuery = BankMovement::query()
            ->with('user')
            ->where('bank_account_id', $main->id)
            ->where('type', BankMovementType::CashDeposit)
            ->when($date, fn ($q) => $q->whereDate('occurred_on', $date))
            ->when($search, fn ($q) => $q->where('notes', 'like', '%'.$search.'%'))
            ->when($user, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.$user.'%')))
            ->orderByDesc('id');

        return view('bank.deposit', [
            'deposits' => $depositsQuery->paginate(30)->withQueryString(),
            'filters' => $filters,
            'hasFilters' => collect($filters)->contains(fn ($v) => filled($v)),
        ]);
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);

        $data = $request->validate([
            'occurred_on' => ['required', 'date'],
            'balance' => ['required', 'numeric'],
            'notes' => ['required', 'string', 'max:255'],
            'kind' => ['nullable', Rule::enum(BankAccountKind::class)],
        ]);

        $kind = BankAccountKind::tryFrom((string) ($data['kind'] ?? '')) ?? BankAccountKind::Main;

        $this->bank->setBalance(
            (int) current_outlet_id(),
            (float) $data['balance'],
            $data['notes'],
            $data['occurred_on'],
            $kind,
        );

        return redirect()->route('bank.index', ['akun' => $kind->value])->with('success', 'Saldo '.$kind->label().' disesuaikan.');
    }
}
