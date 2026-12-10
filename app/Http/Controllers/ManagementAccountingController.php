<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateThinCashOpeningBalanceRequest;
use App\Models\ManagementBankAccount;
use App\Models\ManagementExpenseCategory;
use App\Services\ManagementAccounting\ManagementAccountingAnalyticsService;
use App\Services\ManagementAccounting\ManagementExpenseCategoryHierarchyService;
use App\Services\ManagementAccounting\ManagementExpenseCategoryTreeService;
use App\Support\PlanningWorkbook;
use App\Support\RoleAccess;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ManagementAccountingController extends Controller
{
    public function __construct(
        private readonly ManagementAccountingAnalyticsService $analyticsService,
        private readonly ManagementExpenseCategoryTreeService $categoryTreeService,
        private readonly ManagementExpenseCategoryHierarchyService $categoryHierarchyService,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        abort_unless(RoleAccess::canAccessManagementAccounting($request->user()), 403);

        ManagementBankAccount::ensureManualInstruments();
        $this->categoryHierarchyService->healSelectableExpenseArticles();

        $tab = (string) $request->string('tab');
        // Thin cash («Наличные / карта») lives under График оплат tabs.
        if ($tab === 'cash') {
            return redirect()->route('finance.index', [
                'section' => 'cashflow',
                'cashflow_tab' => 'instruments',
            ]);
        }
        if (! in_array($tab, ['ledger', 'categories'], true)) {
            $tab = 'ledger';
        }

        $periodType = $this->analyticsService->normalizePeriodType((string) $request->string('period_type'));
        $periodAnchor = $request->input('period_anchor');
        $periodAnchor = is_string($periodAnchor) && $periodAnchor !== '' ? $periodAnchor : null;
        $periodFrom = $request->input('period_from');
        $periodFrom = is_string($periodFrom) && $periodFrom !== '' ? $periodFrom : null;
        $periodTo = $request->input('period_to');
        $periodTo = is_string($periodTo) && $periodTo !== '' ? $periodTo : null;
        $kindFilter = (string) $request->string('kind');
        if (! in_array($kindFilter, ['', 'all', 'expense', 'income', 'payroll', 'tax'], true)) {
            $kindFilter = 'all';
        }
        if ($kindFilter === '') {
            $kindFilter = 'all';
        }

        $analytics = $this->analyticsService->build($periodType, $periodAnchor, $periodFrom, $periodTo);

        $activeWorkbookKey = match ($tab) {
            'categories' => 'articles',
            default => 'plan_fact',
        };

        return Inertia::render('Finance/ManagementAccounting/Index', [
            'filters' => [
                'tab' => $tab,
                'period_type' => $periodType,
                'period_anchor' => $analytics['period_anchor'],
                'period_from' => $analytics['period_from'],
                'period_to' => $analytics['period_to'],
                'kind' => $kindFilter,
            ],
            'workbook' => PlanningWorkbook::sheets(
                canBudgeting: RoleAccess::canAccessBudgeting($request->user())
                    && (TenantContext::get()?->featureEnabled('budgeting') ?? false),
                canManagementAccounting: true,
                activeKey: $activeWorkbookKey,
                hostScope: PlanningWorkbook::HOST_UA,
            ),
            'category_tree' => $this->categoryTreeService->treeForUi(),
            'categories' => ManagementExpenseCategory::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id', 'parent_id', 'code', 'name', 'kind', 'flow', 'is_system', 'include_in_budget'])
                ->map(static fn (ManagementExpenseCategory $category): array => [
                    'id' => $category->id,
                    'parent_id' => $category->parent_id,
                    'code' => $category->code,
                    'name' => $category->name,
                    'kind' => $category->kind,
                    'flow' => $category->flow ?? 'out',
                    'is_system' => $category->is_system,
                    'include_in_budget' => (bool) $category->include_in_budget,
                    'source' => self::categorySource($category),
                ]),
            'analytics' => $analytics,
            'budgeting_url' => RoleAccess::canAccessBudgeting($request->user())
                && (TenantContext::get()?->featureEnabled('budgeting') ?? false)
                ? route('budgeting.index')
                : null,
        ]);
    }

    public function updateOpeningBalance(UpdateThinCashOpeningBalanceRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $account = ManagementBankAccount::query()->findOrFail($data['bank_account_id']);
        $account->update([
            'opening_balance' => $data['opening_balance'],
            'opening_balance_as_of' => $data['opening_balance_as_of'] ?? null,
            'opening_balance_source' => $data['opening_balance_source'] ?? 'manual',
        ]);

        return redirect()->route('finance.index', [
            'section' => 'cashflow',
            'cashflow_tab' => 'instruments',
        ])->with('flash', ['type' => 'success', 'message' => 'Стартовое сальдо сохранено.']);
    }

    private static function categorySource(ManagementExpenseCategory $category): string
    {
        if ($category->is_system) {
            return 'system';
        }

        if (str_starts_with($category->code, 'budget_opex_')) {
            return 'budget';
        }

        return 'custom';
    }
}
