<?php

namespace Database\Seeders\Concerns;

use App\Models\CompanyInitiative;
use App\Models\CompanyInitiativeMilestone;
use App\Models\Contractor;
use App\Models\DispositionEntry;
use App\Models\FleetVehicle;
use App\Models\Lead;
use App\Models\LoadBoardPost;
use App\Models\LoadingCargoGroup;
use App\Models\LoadingCargoItem;
use App\Models\LoadingPlannerProject;
use App\Models\Order;
use App\Models\SalaryCoefficient;
use App\Models\SalaryPeriod;
use App\Models\SalesScript;
use App\Models\Tenant;
use App\Models\TransportTemplate;
use App\Models\User;
use App\Services\Saas\TenantConnectorService;
use App\Services\SalaryPayrollService;
use App\Support\DispositionSlot;
use Database\Seeders\SalesScriptsDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sparse showcase modules: integrations, fleet, loadboard, disposition,
 * company planning, payroll, how-much-fits, sales scripts.
 *
 * Expects host seeder constants MARKER / COMPANY_CODE and onlyExistingColumns().
 */
trait SeedsShowcaseSparseModules
{
    private function ensureIntegrations(Tenant $tenant): void
    {
        if (! $tenant->featureEnabled('integrations')) {
            $settings = is_array($tenant->settings) ? $tenant->settings : [];
            $features = is_array($settings['features'] ?? null) ? $settings['features'] : [];
            if (array_is_list($features)) {
                if (! in_array('integrations', $features, true)) {
                    $features[] = 'integrations';
                }
            } else {
                $features['integrations'] = true;
            }
            $settings['features'] = $features;
            $tenant->forceFill(['settings' => $settings])->save();
            $tenant->refresh();
        }

        $service = app(TenantConnectorService::class);
        $existing = collect($service->listSafe($tenant))->keyBy('adapter_key');

        foreach ([
            [
                'adapter_key' => 'one_c_bp',
                'endpoints' => ['odata_base' => 'https://demo-1c.demo-logistics.example/odata/standard.odata'],
                'mapping' => ['counterparties' => 'Catalog_Контрагенты', 'sales' => 'Document_РеализацияТоваровУслуг'],
            ],
            [
                'adapter_key' => 't_bank',
                'endpoints' => ['api_base' => 'https://business.tbank.ru/openapi/demo'],
                'mapping' => ['accounts' => 'accounts', 'statements' => 'statements'],
            ],
            [
                'adapter_key' => 'tochka',
                'endpoints' => ['api_base' => 'https://enter.tochka.com/uapi/demo'],
                'mapping' => ['accounts' => 'account', 'statements' => 'statement'],
            ],
        ] as $def) {
            if ($existing->has($def['adapter_key'])) {
                continue;
            }

            try {
                $service->bind(
                    tenant: $tenant,
                    adapterKey: $def['adapter_key'],
                    endpoints: $def['endpoints'],
                    mapping: $def['mapping'],
                    secrets: [],
                    enabled: true,
                    tenantSelfServe: true,
                    managedBy: 'tenant',
                );
            } catch (\Throwable $e) {
                $this->command?->warn('ShowcaseDemoSeeder integrations: '.$e->getMessage());
            }
        }
    }

    /**
     * @param  list<Contractor>  $carriers
     */
    private function ensureFleet(Tenant $tenant, array $carriers): void
    {
        if (! Schema::hasTable('fleet_vehicles') || $carriers === []) {
            return;
        }

        $defs = [
            ['plate' => 'А123ВС777', 'brand' => 'Volvo FH', 'trailer' => 'Schmitz', 'trailer_plate' => 'АА1234 77', 'carrier' => 0, 'notes' => self::MARKER.' тент 82 м³'],
            ['plate' => 'В456КМ199', 'brand' => 'Scania R450', 'trailer' => 'Krone', 'trailer_plate' => 'ВВ4567 99', 'carrier' => 1, 'notes' => self::MARKER.' реф 33 паллеты'],
            ['plate' => 'Е789ОР750', 'brand' => 'Mercedes Actros', 'trailer' => 'Kögel', 'trailer_plate' => 'СС7890 50', 'carrier' => 2, 'notes' => self::MARKER.' бортовой'],
            ['plate' => 'К321ТУ777', 'brand' => 'MAN TGX', 'trailer' => 'Wielton', 'trailer_plate' => 'ТТ3210 77', 'carrier' => 0, 'notes' => self::MARKER.' негабарит'],
        ];

        foreach ($defs as $def) {
            $carrier = $carriers[$def['carrier']] ?? $carriers[0];
            FleetVehicle::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'tractor_plate' => $def['plate'],
                ],
                $this->onlyExistingColumns('fleet_vehicles', [
                    'owner_contractor_id' => $carrier->id,
                    'tractor_brand' => $def['brand'],
                    'trailer_brand' => $def['trailer'],
                    'trailer_plate' => $def['trailer_plate'],
                    'notes' => $def['notes'],
                ]),
            );
        }
    }

    /**
     * @param  list<Contractor>  $customers
     * @param  list<Lead>  $leads
     * @param  list<Order>  $orders
     */
    private function ensureLoadBoard(
        Tenant $tenant,
        User $manager,
        array $customers,
        array $leads,
        array $orders,
    ): void {
        if (! Schema::hasTable('load_board_posts')) {
            return;
        }

        $defs = [
            [
                'key' => self::MARKER.' LB-MSK-KZN',
                'title' => 'Москва → Казань · паллеты',
                'from' => 'Москва, склад Север',
                'to' => 'Казань, ТЛЦ',
                'status' => 'new',
                'priority' => 'high',
                'rate' => 148000,
                'target' => 118000,
                'cargo' => 'Паллеты FMCG',
                'weight' => 18.5,
                'customer' => 0,
                'lead' => 0,
                'order' => 0,
            ],
            [
                'key' => self::MARKER.' LB-SPB-EKB',
                'title' => 'СПб → Екатеринбург · реф',
                'from' => 'Санкт-Петербург, порт',
                'to' => 'Екатеринбург, РЦ',
                'status' => 'has_offers',
                'priority' => 'urgent',
                'rate' => 210000,
                'target' => 168000,
                'cargo' => 'Охлаждённая продукция',
                'weight' => 16.0,
                'customer' => 1,
                'lead' => 1,
                'order' => 1,
            ],
            [
                'key' => self::MARKER.' LB-NSK-KRS',
                'title' => 'Новосибирск → Красноярск',
                'from' => 'Новосибирск, терминал',
                'to' => 'Красноярск, база',
                'status' => 'in_work',
                'priority' => 'normal',
                'rate' => 255000,
                'target' => 198000,
                'cargo' => 'Оборудование',
                'weight' => 12.2,
                'customer' => 4,
                'lead' => 3,
                'order' => 3,
            ],
            [
                'key' => self::MARKER.' LB-TVER-TULA',
                'title' => 'Тверь → Тула · сборный',
                'from' => 'Тверь, склад',
                'to' => 'Тула, РЦ',
                'status' => 'new',
                'priority' => 'normal',
                'rate' => 72000,
                'target' => 54000,
                'cargo' => 'Сборный груз',
                'weight' => 8.4,
                'customer' => 2,
                'lead' => 5,
                'order' => 4,
            ],
        ];

        foreach ($defs as $i => $def) {
            $attrs = [
                'tenant_id' => $tenant->id,
                'seller_id' => $manager->id,
                'status' => $def['status'],
                'priority' => $def['priority'],
                'title' => $def['title'],
                'loading_location' => $def['from'],
                'unloading_location' => $def['to'],
                'loading_date' => now()->addDays($i)->toDateString(),
                'unloading_date' => now()->addDays($i + 2)->toDateString(),
                'cargo_name' => $def['cargo'],
                'cargo_weight' => $def['weight'],
                'customer_rate' => $def['rate'],
                'customer_rate_currency' => 'RUB',
                'target_carrier_rate' => $def['target'],
                'payment_form' => 'bank',
                'requirements' => 'Тент / гидроборт, 2 водителя по маршруту',
                'seller_comment' => $def['key'],
                'published_at' => now()->subHours(6 - $i),
            ];

            if (isset($customers[$def['customer']])) {
                $attrs['customer_id'] = $customers[$def['customer']]->id;
            }
            if (isset($leads[$def['lead']])) {
                $attrs['lead_id'] = $leads[$def['lead']]->id;
            }
            if (isset($orders[$def['order']])) {
                $attrs['order_id'] = $orders[$def['order']]->id;
            }

            LoadBoardPost::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'seller_comment' => $def['key'],
                ],
                $this->onlyExistingColumns('load_board_posts', $attrs),
            );
        }
    }

    /**
     * @param  list<Order>  $orders
     */
    private function ensureDisposition(Tenant $tenant, User $manager, array $orders): void
    {
        if (! Schema::hasTable('disposition_entries') || $orders === []) {
            return;
        }

        $active = array_values(array_filter(
            $orders,
            static fn (Order $order): bool => in_array($order->status, ['in_progress', 'new'], true),
        ));
        if ($active === []) {
            $active = $orders;
        }

        $locations = [
            'МКАД, 47 км · стоянка Север',
            'Казань, ТЛЦ · ворота 4',
            'Тверь, М-11 · АЗС Газпром',
            'Екатеринбург, РЦ · рамп 2',
            'Новосибирск, терминал А',
        ];

        foreach ($active as $i => $order) {
            foreach ([DispositionSlot::Morning->value, DispositionSlot::Evening->value] as $slotIndex => $slot) {
                $dayOffset = $i % 3;
                DispositionEntry::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'order_id' => $order->id,
                        'date' => now()->subDays($dayOffset)->toDateString(),
                        'slot' => $slot,
                    ],
                    $this->onlyExistingColumns('disposition_entries', [
                        'location' => $locations[($i + $slotIndex) % count($locations)],
                        'comment' => $slot === DispositionSlot::Morning->value
                            ? self::MARKER.' утренний контроль'
                            : self::MARKER.' вечерний статус',
                        'recorded_at' => now()->subHours($i + $slotIndex + 1),
                        'recorded_by' => $manager->id,
                    ]),
                );
            }
        }
    }

    private function ensureCompanyPlanning(Tenant $tenant, User $admin, User $manager): void
    {
        if (! Schema::hasTable('company_initiatives')) {
            return;
        }

        $defs = [
            [
                'title' => 'Снизить дебиторку до 21 дня',
                'status' => 'active',
                'priority' => 'high',
                'direction' => 'finance',
                'goal' => 'Ускорить оплату по ключевым клиентам Demo Logistics',
                'progress' => 45,
                'risk' => 'normal',
                'budget' => 180000,
                'milestones' => [
                    ['title' => 'Реестр просрочек', 'status' => 'completed', 'progress' => 100],
                    ['title' => 'Эскалация >14 дней', 'status' => 'in_progress', 'progress' => 40],
                    ['title' => 'Автонапоминания', 'status' => 'planned', 'progress' => 0],
                ],
            ],
            [
                'title' => 'Заполнить собственный парк на 80%',
                'status' => 'active',
                'priority' => 'normal',
                'direction' => 'operations',
                'goal' => 'Поднять утилизацию сцепок на маршрутах МСК–Поволжье',
                'progress' => 30,
                'risk' => 'high',
                'budget' => 420000,
                'milestones' => [
                    ['title' => 'График диспозиции', 'status' => 'in_progress', 'progress' => 55],
                    ['title' => 'Резерв перевозчиков', 'status' => 'planned', 'progress' => 10],
                ],
            ],
            [
                'title' => 'Внедрить скрипты продаж',
                'status' => 'active',
                'priority' => 'high',
                'direction' => 'sales',
                'goal' => 'Стандартизировать первичный запрос ставки и холодный звонок',
                'progress' => 70,
                'risk' => 'low',
                'budget' => 90000,
                'milestones' => [
                    ['title' => 'Пилот на 2 менеджерах', 'status' => 'completed', 'progress' => 100],
                    ['title' => 'Разбор возражений', 'status' => 'in_progress', 'progress' => 60],
                ],
            ],
            [
                'title' => 'Онбординг новых логистов',
                'status' => 'on_hold',
                'priority' => 'normal',
                'direction' => 'hr',
                'goal' => 'Сократить выход на самостоятельные сделки до 3 недель',
                'progress' => 15,
                'risk' => 'normal',
                'budget' => 150000,
                'milestones' => [
                    ['title' => 'Чек-лист первой недели', 'status' => 'planned', 'progress' => 20],
                ],
            ],
        ];

        foreach ($defs as $i => $def) {
            $initiative = CompanyInitiative::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'title' => $def['title'],
                ],
                $this->onlyExistingColumns('company_initiatives', [
                    'description' => self::MARKER.' '.$def['goal'],
                    'goal' => $def['goal'],
                    'expected_result' => $def['goal'],
                    'status' => $def['status'],
                    'priority' => $def['priority'],
                    'direction' => $def['direction'],
                    'starts_on' => now()->subDays(20 - $i * 3)->toDateString(),
                    'ends_on' => now()->addDays(40 + $i * 7)->toDateString(),
                    'owner_id' => $i % 2 === 0 ? $manager->id : $admin->id,
                    'created_by' => $admin->id,
                    'planned_budget_amount' => $def['budget'],
                    'budget_currency' => 'RUB',
                    'progress_percent' => $def['progress'],
                    'risk_level' => $def['risk'],
                    'risk_summary' => $def['risk'] === 'high'
                        ? 'Нужен резерв перевозчиков на пик'
                        : null,
                    'metadata' => ['showcase' => self::MARKER],
                ]),
            );

            if (! Schema::hasTable('company_initiative_milestones')) {
                continue;
            }

            foreach ($def['milestones'] as $sort => $milestone) {
                CompanyInitiativeMilestone::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'company_initiative_id' => $initiative->id,
                        'title' => $milestone['title'],
                    ],
                    $this->onlyExistingColumns('company_initiative_milestones', [
                        'responsible_id' => $manager->id,
                        'description' => self::MARKER,
                        'done_criteria' => 'Принято на планёрке',
                        'status' => $milestone['status'],
                        'priority' => 'normal',
                        'starts_on' => now()->subDays(10 - $sort)->toDateString(),
                        'ends_on' => now()->addDays(14 + $sort * 5)->toDateString(),
                        'completed_on' => $milestone['status'] === 'completed'
                            ? now()->subDays(2)->toDateString()
                            : null,
                        'progress_percent' => $milestone['progress'],
                        'sort_order' => ($sort + 1) * 10,
                    ]),
                );
            }
        }
    }

    private function ensurePayroll(Tenant $tenant, User $admin, User $manager): void
    {
        if (! Schema::hasTable('salary_coefficients') || ! Schema::hasTable('salary_periods')) {
            return;
        }

        foreach ([$manager, $admin] as $user) {
            $match = [
                'manager_id' => $user->id,
                'effective_from' => now()->startOfYear()->toDateString(),
            ];
            if (Schema::hasColumn('salary_coefficients', 'tenant_id')) {
                $match['tenant_id'] = $tenant->id;
            }

            SalaryCoefficient::query()->updateOrCreate(
                $match,
                $this->onlyExistingColumns('salary_coefficients', [
                    'tenant_id' => $tenant->id,
                    'base_salary' => $user->id === $manager->id ? 65000 : 90000,
                    'bonus_percent' => $user->id === $manager->id ? 8 : 5,
                    'effective_to' => null,
                    'is_active' => true,
                ]),
            );
        }

        if (Schema::hasColumn('orders', 'delta')) {
            Order::query()
                ->where('tenant_id', $tenant->id)
                ->where('order_number', 'like', 'ORD-SHOW-%')
                ->where(function ($q): void {
                    $q->whereNull('delta')->orWhere('delta', 0);
                })
                ->each(function (Order $order): void {
                    $customer = (float) $order->customer_rate;
                    $carrier = (float) ($order->carrier_rate ?? round($customer * 0.76, 2));
                    $order->forceFill(['delta' => max(0, $customer - $carrier)])->save();
                });
        }

        $payroll = app(SalaryPayrollService::class);
        $anchor = now()->startOfMonth()->toDateString();
        $period = $payroll->findPeriodForMonthAndType('h1', $anchor);

        if ($period === null) {
            $period = $payroll->createPeriod([
                'period_type' => 'h1',
                'period_start' => $anchor,
                'notes' => self::MARKER.' декабрь H1',
            ], $admin->id);
        } else {
            $period->forceFill([
                'notes' => self::MARKER.' декабрь H1',
            ])->save();
        }

        try {
            $payroll->recalculatePeriod($period->fresh() ?? $period);
        } catch (\Throwable $e) {
            $this->command?->warn('ShowcaseDemoSeeder payroll: '.$e->getMessage());
        }
    }

    /**
     * @param  list<Lead>  $leads
     * @param  list<Order>  $orders
     */
    private function ensureHowMuchFits(
        Tenant $tenant,
        User $admin,
        User $manager,
        array $leads,
        array $orders,
    ): void {
        if (! Schema::hasTable('loading_planner_projects')) {
            return;
        }

        $template = null;
        if (Schema::hasTable('transport_templates')) {
            $template = TransportTemplate::query()
                ->where(function ($q) use ($tenant): void {
                    $q->where('tenant_id', $tenant->id)->orWhereNull('tenant_id');
                })
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->first();
        }

        $defs = [
            [
                'name' => 'Паллеты Москва → Казань',
                'status' => 'ready',
                'lead' => 0,
                'order' => 0,
                'groups' => [
                    [
                        'name' => 'Клиент А · паллеты',
                        'color' => '#2F6FED',
                        'items' => [
                            ['name' => 'Паллета EUR', 'qty' => 18, 'l' => 1200, 'w' => 800, 'h' => 1600, 'kg' => 420],
                            ['name' => 'Паллета FIN', 'qty' => 6, 'l' => 1200, 'w' => 1000, 'h' => 1500, 'kg' => 380],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Оборудование Новосибирск',
                'status' => 'draft',
                'lead' => 3,
                'order' => 3,
                'groups' => [
                    [
                        'name' => 'Станки',
                        'color' => '#0F766E',
                        'items' => [
                            ['name' => 'Станок в обрешётке', 'qty' => 2, 'l' => 2400, 'w' => 1200, 'h' => 1800, 'kg' => 1800],
                            ['name' => 'Ящик ЗИП', 'qty' => 4, 'l' => 800, 'w' => 600, 'h' => 600, 'kg' => 95],
                        ],
                    ],
                ],
            ],
        ];

        foreach ($defs as $i => $def) {
            $project = LoadingPlannerProject::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => $def['name'],
                    'user_id' => $i === 0 ? $manager->id : $admin->id,
                ],
                $this->onlyExistingColumns('loading_planner_projects', [
                    'lead_id' => $leads[$def['lead']]->id ?? null,
                    'order_id' => $orders[$def['order']]->id ?? null,
                    'selected_transport_template_id' => $template?->id,
                    'status' => $def['status'],
                    'notes' => self::MARKER,
                    'calculation' => [
                        'fill_percent' => 72 - $i * 12,
                        'payload_kg' => 14500 - $i * 2000,
                        'showcase' => self::MARKER,
                    ],
                ]),
            );

            if (! Schema::hasTable('loading_cargo_groups')) {
                continue;
            }

            foreach ($def['groups'] as $gIndex => $groupDef) {
                $group = LoadingCargoGroup::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'loading_planner_project_id' => $project->id,
                        'name' => $groupDef['name'],
                    ],
                    $this->onlyExistingColumns('loading_cargo_groups', [
                        'recipient_name' => 'Склад получателя',
                        'color' => $groupDef['color'],
                        'sort_order' => ($gIndex + 1) * 10,
                    ]),
                );

                if (! Schema::hasTable('loading_cargo_items')) {
                    continue;
                }

                foreach ($groupDef['items'] as $itemIndex => $item) {
                    LoadingCargoItem::query()->updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'loading_cargo_group_id' => $group->id,
                            'name' => $item['name'],
                        ],
                        $this->onlyExistingColumns('loading_cargo_items', [
                            'client_key' => 'show-'.$project->id.'-'.$gIndex.'-'.$itemIndex,
                            'package_type' => 'pallet',
                            'quantity' => $item['qty'],
                            'length_mm' => $item['l'],
                            'width_mm' => $item['w'],
                            'height_mm' => $item['h'],
                            'weight_kg' => $item['kg'],
                            'can_rotate' => true,
                            'stackable' => true,
                            'max_stack' => 2,
                            'can_tilt' => false,
                            'color' => $groupDef['color'],
                            'sort_order' => ($itemIndex + 1) * 10,
                        ]),
                    );
                }
            }
        }
    }

    private function ensureScripts(Tenant $tenant): void
    {
        if (! Schema::hasTable('sales_scripts')) {
            return;
        }

        $owned = SalesScript::query()->where('tenant_id', $tenant->id)->count();
        if ($owned > 0) {
            return;
        }

        $orphans = SalesScript::withoutGlobalScopes()
            ->whereNull('tenant_id')
            ->count();

        if ($orphans > 0) {
            SalesScript::withoutGlobalScopes()
                ->whereNull('tenant_id')
                ->update(['tenant_id' => $tenant->id]);

            foreach ([
                'sales_script_versions',
                'sales_script_nodes',
                'sales_script_transitions',
                'sales_script_capture_fields',
                'sales_script_reaction_classes',
            ] as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id')) {
                    DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $tenant->id]);
                }
            }

            return;
        }

        try {
            $this->call(SalesScriptsDemoSeeder::class);
        } catch (\Throwable $e) {
            $this->command?->warn('ShowcaseDemoSeeder scripts: '.$e->getMessage());
        }
    }

    /**
     * @return array{fleet: int, loadboard: int, disposition: int, initiatives: int, payroll: int, howmuchfits: int, scripts: int, connectors: int}
     */
    private function sparseModuleCounts(Tenant $tenant): array
    {
        return [
            'fleet' => Schema::hasTable('fleet_vehicles')
                ? FleetVehicle::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'loadboard' => Schema::hasTable('load_board_posts')
                ? LoadBoardPost::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'disposition' => Schema::hasTable('disposition_entries')
                ? DispositionEntry::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'initiatives' => Schema::hasTable('company_initiatives')
                ? CompanyInitiative::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'payroll' => Schema::hasTable('salary_periods')
                ? SalaryPeriod::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'howmuchfits' => Schema::hasTable('loading_planner_projects')
                ? LoadingPlannerProject::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'scripts' => Schema::hasTable('sales_scripts')
                ? SalesScript::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            'connectors' => count(app(TenantConnectorService::class)->listSafe($tenant)),
        ];
    }
}
