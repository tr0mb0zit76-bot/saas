<?php

namespace Database\Seeders;

use App\Models\Contractor;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderLeg;
use App\Models\PaymentSchedule;
use App\Models\RoutePoint;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\Concerns\SeedsShowcaseSparseModules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent realistic CRM rows for the lab «демо компания» (tenant slug demo).
 * Safe to re-run; keyed by stable showcase markers. Neutral demo names only.
 * Purges faker / smoke / «Тест …» rows so showcase screenshots stay clean.
 *
 *   php artisan db:seed --class=ShowcaseDemoSeeder --force
 */
class ShowcaseDemoSeeder extends Seeder
{
    use SeedsShowcaseSparseModules;

    public const MARKER = 'SHOWCASE-DEMO';

    /** Short company cipher shown in the orders «Компания» column (order numbering). */
    public const COMPANY_CODE = 'ДЕМОЛОГ';

    public function run(): void
    {
        if (! Schema::hasTable('tenants') || ! Schema::hasTable('users')) {
            $this->command?->error('Run migrations first.');

            return;
        }

        TenantContext::bypass(true);

        $slug = (string) config('saas.default_tenant_slug', 'demo');
        $tenant = Tenant::query()->where('slug', $slug)->first();
        if ($tenant === null) {
            TenantContext::bypass(false);
            $this->command?->warn('ShowcaseDemoSeeder: tenant '.$slug.' missing — run SaasDemoSeeder first.');

            return;
        }

        TenantContext::set($tenant);

        $admin = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', 'admin@saas.local')
            ->first();
        $manager = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', 'manager@saas.local')
            ->first() ?? $admin;

        if ($admin === null || $manager === null) {
            TenantContext::bypass(false);
            $this->command?->warn('ShowcaseDemoSeeder: demo users missing — run SaasDemoSeeder first.');

            return;
        }

        $this->polishDemoUsers($admin, $manager);
        $this->purgeContaminatedRows($tenant);

        $own = $this->ensureOwnCompany($tenant, $admin);
        $customers = $this->ensureCustomers($tenant, $admin, $manager);
        $carriers = $this->ensureCarriers($tenant, $admin, $manager);
        $leads = $this->ensureLeads($tenant, $manager, $customers);
        $orders = $this->ensureOrders($tenant, $admin, $manager, $own, $customers, $carriers, $leads);
        $this->ensurePayments($tenant, $orders);
        $this->ensureIntegrations($tenant);
        $this->ensureFleet($tenant, $carriers);
        $this->ensureLoadBoard($tenant, $manager, $customers, $leads, $orders);
        $this->ensureDisposition($tenant, $manager, $orders);
        $this->ensureCompanyPlanning($tenant, $admin, $manager);
        $this->ensurePayroll($tenant, $admin, $manager);
        $this->ensureHowMuchFits($tenant, $admin, $manager, $leads, $orders);
        $this->ensureScripts($tenant);

        $sparse = $this->sparseModuleCounts($tenant);
        $summary = sprintf(
            'ShowcaseDemoSeeder OK — contractors=%d leads=%d orders=%d payments=%d fleet=%d loadboard=%d disposition=%d initiatives=%d payroll=%d howmuchfits=%d scripts=%d connectors=%d',
            Contractor::query()->where('tenant_id', $tenant->id)->count(),
            Lead::query()->where('tenant_id', $tenant->id)->count(),
            Order::query()->where('tenant_id', $tenant->id)->count(),
            Schema::hasTable('payment_schedules')
                ? PaymentSchedule::query()->where('tenant_id', $tenant->id)->count()
                : 0,
            $sparse['fleet'],
            $sparse['loadboard'],
            $sparse['disposition'],
            $sparse['initiatives'],
            $sparse['payroll'],
            $sparse['howmuchfits'],
            $sparse['scripts'],
            $sparse['connectors'],
        );

        TenantContext::bypass(false);

        $this->command?->info($summary);
    }

    private function polishDemoUsers(User $admin, User $manager): void
    {
        $admin->forceFill(['name' => 'Анна Админ'])->save();
        $manager->forceFill(['name' => 'Игорь Менеджер'])->save();
    }

    /**
     * Drop faker Latin titles, smoke multi-leg rows, and non-showcase orders
     * so the leads/orders index only shows Demo Logistics content.
     */
    private function purgeContaminatedRows(Tenant $tenant): void
    {
        // Keep only LD-SHOW-* / ORD-SHOW-* rows visible in showcase shot tables.
        $purgeLeadIds = Lead::query()
            ->where('tenant_id', $tenant->id)
            ->where(function ($q): void {
                $q->where('number', 'not like', 'LD-SHOW-%')
                    ->orWhere('title', 'like', 'Smoke%')
                    ->orWhere('title', 'like', '%multi-leg%');
            })
            ->pluck('id');

        if ($purgeLeadIds->isNotEmpty()) {
            if (Schema::hasColumn('leads', 'deleted_at')) {
                Lead::query()->whereIn('id', $purgeLeadIds)->forceDelete();
            } else {
                Lead::query()->whereIn('id', $purgeLeadIds)->delete();
            }
            $this->command?->warn('ShowcaseDemoSeeder: purged '.$purgeLeadIds->count().' contaminated leads.');
        }

        $purgeOrderIds = Order::query()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'not like', 'ORD-SHOW-%')
            ->pluck('id');

        if ($purgeOrderIds->isNotEmpty()) {
            $this->deleteOrdersCascade($purgeOrderIds->all());
            $this->command?->warn('ShowcaseDemoSeeder: purged '.$purgeOrderIds->count().' contaminated orders.');
        }

        // Rename leftover SaasDemoSeeder «Тест …» counterparties out of shot tables.
        Contractor::query()
            ->where('tenant_id', $tenant->id)
            ->where(function ($q): void {
                $q->where('name', 'like', '%Тест%')
                    ->orWhere('name', 'like', '%Test%')
                    ->orWhere('name', 'like', '%Smoke%');
            })
            ->each(function (Contractor $contractor): void {
                if ($contractor->type === 'carrier' || str_contains(mb_strtolower($contractor->name), 'перевоз')) {
                    $contractor->forceFill([
                        'name' => 'ООО «Север Трак»',
                        'full_name' => 'ООО «Север Трак»',
                        'email' => 'fleet@severtruck.demo',
                    ])->save();
                } else {
                    $contractor->forceFill([
                        'name' => 'ООО «Партнёр Снаб»',
                        'full_name' => 'ООО «Партнёр Снаб»',
                        'email' => 'ops@partner.demo',
                    ])->save();
                }
            });
    }

    /**
     * @param  list<int|string>  $orderIds
     */
    private function deleteOrdersCascade(array $orderIds): void
    {
        if ($orderIds === []) {
            return;
        }

        if (Schema::hasTable('payment_schedules')) {
            PaymentSchedule::query()->whereIn('order_id', $orderIds)->delete();
        }

        if (Schema::hasTable('order_legs')) {
            $legIds = OrderLeg::query()->whereIn('order_id', $orderIds)->pluck('id');
            if ($legIds->isNotEmpty() && Schema::hasTable('route_points')) {
                RoutePoint::query()->whereIn('order_leg_id', $legIds)->delete();
            }
            if ($legIds->isNotEmpty() && Schema::hasTable('leg_contractor_assignments')) {
                $assignmentIds = DB::table('leg_contractor_assignments')
                    ->whereIn('order_leg_id', $legIds)
                    ->pluck('id');
                if ($assignmentIds->isNotEmpty() && Schema::hasTable('leg_costs')) {
                    DB::table('leg_costs')->whereIn('leg_contractor_assignment_id', $assignmentIds)->delete();
                }
                DB::table('leg_contractor_assignments')->whereIn('order_leg_id', $legIds)->delete();
            }
            if ($legIds->isNotEmpty() && Schema::hasTable('leg_costs')) {
                DB::table('leg_costs')->whereIn('order_leg_id', $legIds)->delete();
            }
            if ($legIds->isNotEmpty() && Schema::hasTable('cargo_leg')) {
                DB::table('cargo_leg')->whereIn('order_leg_id', $legIds)->delete();
            }
            OrderLeg::query()->whereIn('order_id', $orderIds)->delete();
        }

        if (Schema::hasColumn('orders', 'deleted_at')) {
            Order::query()->whereIn('id', $orderIds)->forceDelete();
        } else {
            Order::query()->whereIn('id', $orderIds)->delete();
        }
    }

    private function ensureOwnCompany(Tenant $tenant, User $admin): ?Contractor
    {
        if (! Schema::hasColumn('contractors', 'is_own_company')) {
            return null;
        }

        $attrs = [
            'type' => 'customer',
            'name' => 'ООО «Демо Экспедиция»',
            'full_name' => 'ООО «Демо Экспедиция»',
            'is_own_company' => true,
            'is_active' => true,
            'is_verified' => true,
            'phone' => '+7 (495) 320-10-01',
            'email' => 'office@demo.traklo.pro',
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ];

        if (Schema::hasColumn('contractors', 'metadata')) {
            $attrs['metadata'] = ['order_company_code' => self::COMPANY_CODE];
        }

        return Contractor::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'inn' => '7700000001',
            ],
            $attrs,
        );
    }

    /**
     * @return list<Contractor>
     */
    private function ensureCustomers(Tenant $tenant, User $admin, User $manager): array
    {
        $rows = [
            ['inn' => '7701234501', 'name' => 'ООО «СеверЛогистик»', 'phone' => '+7 (495) 111-22-01', 'email' => 'ops@severlog.demo'],
            ['inn' => '7701234502', 'name' => 'ООО «Волга Трейд»', 'phone' => '+7 (846) 200-30-02', 'email' => 'logistics@volga.demo'],
            ['inn' => '7701234503', 'name' => 'ИП Орлов А.С.', 'phone' => '+7 (812) 400-50-03', 'email' => 'orlov@spb.demo'],
            ['inn' => '7701234504', 'name' => 'АО «УралСнаб»', 'phone' => '+7 (343) 600-70-04', 'email' => 'supply@ural.demo'],
            ['inn' => '7701234505', 'name' => 'ООО «Транс-Вест»', 'phone' => '+7 (495) 700-80-05', 'email' => 'desk@transwest.demo'],
        ];

        return array_map(fn (array $row) => $this->upsertContractor($tenant, $admin, $manager, 'customer', $row), $rows);
    }

    /**
     * @return list<Contractor>
     */
    private function ensureCarriers(Tenant $tenant, User $admin, User $manager): array
    {
        $rows = [
            ['inn' => '7801987601', 'name' => 'ИП «Быстрый Рейс»', 'phone' => '+7 (812) 210-00-11', 'email' => 'dispatch@fast.demo'],
            ['inn' => '7801987602', 'name' => 'ООО «Линия 36»', 'phone' => '+7 (473) 220-00-12', 'email' => 'fleet@line36.demo'],
            ['inn' => '7801987603', 'name' => 'ООО «Дорога Юг»', 'phone' => '+7 (861) 230-00-13', 'email' => 'office@southroad.demo'],
        ];

        return array_map(fn (array $row) => $this->upsertContractor($tenant, $admin, $manager, 'carrier', $row), $rows);
    }

    /**
     * @param  array{inn: string, name: string, phone: string, email: string}  $row
     */
    private function upsertContractor(Tenant $tenant, User $admin, User $manager, string $type, array $row): Contractor
    {
        $attrs = [
            'type' => $type,
            'name' => $row['name'],
            'full_name' => $row['name'],
            'phone' => $row['phone'],
            'email' => $row['email'],
            'is_active' => true,
            'is_verified' => true,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ];

        if (Schema::hasColumn('contractors', 'owner_id')) {
            $attrs['owner_id'] = $manager->id;
        }

        return Contractor::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'inn' => $row['inn'],
            ],
            $attrs,
        );
    }

    /**
     * @param  list<Contractor>  $customers
     * @return list<Lead>
     */
    private function ensureLeads(Tenant $tenant, User $manager, array $customers): array
    {
        if (! Schema::hasTable('leads')) {
            return [];
        }

        $defs = [
            [
                'number' => 'LD-SHOW-1001',
                'status' => 'new',
                'title' => 'Москва → Казань · тент 20 т',
                'loading_location' => 'Москва',
                'unloading_location' => 'Казань',
                'target_price' => 98000,
                'customer' => 0,
            ],
            [
                'number' => 'LD-SHOW-1002',
                'status' => 'qualification',
                'title' => 'СПб → Екатеринбург · рефрижератор',
                'loading_location' => 'Санкт-Петербург',
                'unloading_location' => 'Екатеринбург',
                'target_price' => 185000,
                'customer' => 1,
            ],
            [
                'number' => 'LD-SHOW-1003',
                'status' => 'calculation',
                'title' => 'Нижний Новгород → Самара · сборный',
                'loading_location' => 'Нижний Новгород',
                'unloading_location' => 'Самара',
                'target_price' => 64000,
                'customer' => 2,
            ],
            [
                'number' => 'LD-SHOW-1004',
                'status' => 'proposal_ready',
                'title' => 'Новосибирск → Красноярск · негабарит',
                'loading_location' => 'Новосибирск',
                'unloading_location' => 'Красноярск',
                'target_price' => 240000,
                'customer' => 3,
            ],
            [
                'number' => 'LD-SHOW-1005',
                'status' => 'negotiation',
                'title' => 'Калуга → Ростов-на-Дону · FTL',
                'loading_location' => 'Калуга',
                'unloading_location' => 'Ростов-на-Дону',
                'target_price' => 132000,
                'customer' => 4,
            ],
            [
                'number' => 'LD-SHOW-1006',
                'status' => 'won',
                'title' => 'Тверь → Тула · паллеты',
                'loading_location' => 'Тверь',
                'unloading_location' => 'Тула',
                'target_price' => 52000,
                'customer' => 0,
            ],
            [
                'number' => 'LD-SHOW-1007',
                'status' => 'proposal_sent',
                'title' => 'Воронеж → Краснодар · тент 82 м³',
                'loading_location' => 'Воронеж',
                'unloading_location' => 'Краснодар',
                'target_price' => 118000,
                'customer' => 1,
            ],
            [
                'number' => 'LD-SHOW-1008',
                'status' => 'qualification',
                'title' => 'Ярославль → Нижний Новгород · LTL',
                'loading_location' => 'Ярославль',
                'unloading_location' => 'Нижний Новгород',
                'target_price' => 47000,
                'customer' => 2,
            ],
        ];

        $out = [];
        foreach ($defs as $def) {
            $attrs = [
                'tenant_id' => $tenant->id,
                'responsible_id' => $manager->id,
                'status' => $def['status'],
                'source' => 'website',
                'title' => $def['title'],
                'description' => self::MARKER.' · демо-лид для витрины Traklo Pro',
                'transport_type' => 'ftl',
                'loading_location' => $def['loading_location'],
                'unloading_location' => $def['unloading_location'],
                'planned_shipping_date' => now()->addDays(3),
                'target_price' => $def['target_price'],
                'target_currency' => 'RUB',
                'calculated_cost' => round($def['target_price'] * 0.72, 2),
                'expected_margin' => round($def['target_price'] * 0.18, 2),
                'counterparty_id' => $customers[$def['customer']]->id,
            ];

            $out[] = Lead::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'number' => $def['number']],
                $this->onlyExistingColumns('leads', $attrs),
            );
        }

        return $out;
    }

    /**
     * @param  list<Contractor>  $customers
     * @param  list<Contractor>  $carriers
     * @param  list<Lead>  $leads
     * @return list<Order>
     */
    private function ensureOrders(
        Tenant $tenant,
        User $admin,
        User $manager,
        ?Contractor $own,
        array $customers,
        array $carriers,
        array $leads,
    ): array {
        if (! Schema::hasTable('orders')) {
            return [];
        }

        $defs = [
            [
                'order_number' => 'ORD-SHOW-2001',
                'status' => 'in_progress',
                'customer' => 0,
                'carrier' => 0,
                'customer_rate' => 148000,
                'carrier_rate' => 112000,
                'from_city' => 'Москва',
                'from' => 'Москва, склад Север',
                'to_city' => 'Казань',
                'to' => 'Казань, ТЛЦ',
                'lead' => 0,
            ],
            [
                'order_number' => 'ORD-SHOW-2002',
                'status' => 'new',
                'customer' => 1,
                'carrier' => 1,
                'customer_rate' => 210000,
                'carrier_rate' => 168000,
                'from_city' => 'Санкт-Петербург',
                'from' => 'Санкт-Петербург, порт',
                'to_city' => 'Екатеринбург',
                'to' => 'Екатеринбург, РЦ',
                'lead' => 1,
            ],
            [
                'order_number' => 'ORD-SHOW-2003',
                'status' => 'completed',
                'customer' => 4,
                'carrier' => 2,
                'customer_rate' => 96000,
                'carrier_rate' => 74000,
                'from_city' => 'Калуга',
                'from' => 'Калуга, завод',
                'to_city' => 'Ростов-на-Дону',
                'to' => 'Ростов-на-Дону, склад Юг',
                'lead' => 4,
            ],
            [
                'order_number' => 'ORD-SHOW-2004',
                'status' => 'in_progress',
                'customer' => 3,
                'carrier' => 0,
                'customer_rate' => 255000,
                'carrier_rate' => 198000,
                'from_city' => 'Новосибирск',
                'from' => 'Новосибирск, терминал',
                'to_city' => 'Красноярск',
                'to' => 'Красноярск, база',
                'lead' => 3,
            ],
            [
                'order_number' => 'ORD-SHOW-2005',
                'status' => 'new',
                'customer' => 2,
                'carrier' => 1,
                'customer_rate' => 72000,
                'carrier_rate' => 54000,
                'from_city' => 'Тверь',
                'from' => 'Тверь, склад',
                'to_city' => 'Тула',
                'to' => 'Тула, РЦ',
                'lead' => 5,
            ],
        ];

        $out = [];
        foreach ($defs as $i => $def) {
            $margin = $def['customer_rate'] - $def['carrier_rate'];
            $attrs = [
                'tenant_id' => $tenant->id,
                'company_code' => self::COMPANY_CODE,
                'manager_id' => $manager->id,
                'order_owner_id' => $manager->id,
                'order_date' => now()->subDays(5 - $i)->toDateString(),
                'loading_date' => now()->addDays($i)->toDateString(),
                'unloading_date' => now()->addDays($i + 2)->toDateString(),
                'customer_rate' => $def['customer_rate'],
                'delta' => $margin,
                'additional_expenses' => 3500,
                'insurance' => 0,
                'bonus' => 0,
                'salary_accrued' => round($margin * 0.08, 2),
                'salary_paid' => 0,
                'status' => $def['status'],
                'payment_status' => $def['status'] === 'completed' ? 'partial' : 'pending',
                'is_active' => true,
                'customer_id' => $customers[$def['customer']]->id,
                'carrier_id' => $carriers[$def['carrier']]->id,
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
                'special_notes' => self::MARKER,
                'customer_contact_name' => 'Анна Менеджер',
                'customer_contact_phone' => '+7 (495) 100-20-30',
                'carrier_contact_name' => 'Игорь Диспетчер',
                'carrier_contact_phone' => '+7 (812) 300-40-50',
            ];

            if (Schema::hasColumn('orders', 'carrier_rate')) {
                $attrs['carrier_rate'] = $def['carrier_rate'];
            }

            if ($own !== null && Schema::hasColumn('orders', 'own_company_id')) {
                $attrs['own_company_id'] = $own->id;
            }

            if (isset($leads[$def['lead']]) && Schema::hasColumn('orders', 'lead_id')) {
                $attrs['lead_id'] = $leads[$def['lead']]->id;
            }

            $order = Order::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'order_number' => $def['order_number']],
                $this->onlyExistingColumns('orders', $attrs),
            );

            $order->setAttribute('showcase_carrier_rate', $def['carrier_rate']);

            $this->ensureOrderRoute(
                $tenant,
                $order,
                $def['from_city'],
                $def['from'],
                $def['to_city'],
                $def['to'],
                $i,
            );
            $out[] = $order;
        }

        // Fix any leftover SHOW/ORD codes on showcase orders.
        Order::query()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'ORD-SHOW-%')
            ->where('company_code', '!=', self::COMPANY_CODE)
            ->update(['company_code' => self::COMPANY_CODE]);

        return $out;
    }

    private function ensureOrderRoute(
        Tenant $tenant,
        Order $order,
        string $fromCity,
        string $from,
        string $toCity,
        string $to,
        int $seqBias,
    ): void {
        if (! Schema::hasTable('order_legs')) {
            return;
        }

        $leg = OrderLeg::query()->updateOrCreate(
            [
                'order_id' => $order->id,
                'sequence' => 1,
            ],
            [
                'tenant_id' => $tenant->id,
                'type' => 'transport',
                'description' => 'Плечо 1 · '.self::MARKER,
                'metadata' => ['showcase' => true],
            ],
        );

        if (! Schema::hasTable('route_points')) {
            return;
        }

        // Disposition «В пути»: actual loading set, actual unloading still null.
        $markInTransit = in_array((string) $order->status, ['in_progress', 'new'], true)
            && $seqBias <= 1;

        $loading = [
            'tenant_id' => $tenant->id,
            'planned_date' => now()->addDays($seqBias)->toDateString(),
            'actual_date' => $markInTransit ? now()->subDays(max(0, 1 - $seqBias))->toDateString() : null,
            'contact_person' => 'Склад отгрузки',
            'contact_phone' => '+7 (495) 111-00-01',
            'instructions' => $from,
            'sender_name' => $from,
            'metadata' => [
                'showcase_address' => $from,
                'normalized_data' => ['city' => $fromCity],
            ],
        ];
        if (Schema::hasColumn('route_points', 'address')) {
            $loading['address'] = $from;
        }
        if (Schema::hasColumn('route_points', 'normalized_data')) {
            $loading['normalized_data'] = ['city' => $fromCity];
        }

        RoutePoint::query()->updateOrCreate(
            [
                'order_leg_id' => $leg->id,
                'type' => 'loading',
                'sequence' => 1,
            ],
            $this->onlyExistingColumns('route_points', $loading),
        );

        $unloading = [
            'tenant_id' => $tenant->id,
            'planned_date' => now()->addDays($seqBias + 2)->toDateString(),
            'actual_date' => null,
            'contact_person' => 'Склад приёмки',
            'contact_phone' => '+7 (843) 222-00-02',
            'instructions' => $to,
            'recipient_name' => $to,
            'metadata' => [
                'showcase_address' => $to,
                'normalized_data' => ['city' => $toCity],
            ],
        ];
        if (Schema::hasColumn('route_points', 'address')) {
            $unloading['address'] = $to;
        }
        if (Schema::hasColumn('route_points', 'normalized_data')) {
            $unloading['normalized_data'] = ['city' => $toCity];
        }

        RoutePoint::query()->updateOrCreate(
            [
                'order_leg_id' => $leg->id,
                'type' => 'unloading',
                'sequence' => 2,
            ],
            $this->onlyExistingColumns('route_points', $unloading),
        );
    }

    /**
     * @param  list<Order>  $orders
     */
    private function ensurePayments(Tenant $tenant, array $orders): void
    {
        if (! Schema::hasTable('payment_schedules') || $orders === []) {
            return;
        }

        foreach ($orders as $i => $order) {
            $customerAmount = (float) $order->customer_rate;
            $carrierAmount = (float) ($order->getAttribute('showcase_carrier_rate')
                ?? $order->carrier_rate
                ?? round($customerAmount * 0.76, 2));
            $advance = round($customerAmount * 0.4, 2);
            $rest = round($customerAmount - $advance, 2);

            PaymentSchedule::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'order_id' => $order->id,
                    'party' => 'customer',
                    'type' => 'prepayment',
                    'notes' => self::MARKER.' advance',
                ],
                [
                    'amount' => $advance,
                    'paid_amount' => $i === 2 ? $advance : 0,
                    'remaining_amount' => $i === 2 ? 0 : $advance,
                    'planned_date' => now()->addDays($i)->toDateString(),
                    'actual_date' => $i === 2 ? now()->subDay()->toDateString() : null,
                    'status' => $i === 2 ? 'paid' : 'pending',
                    'counterparty_id' => $order->customer_id,
                ],
            );

            PaymentSchedule::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'order_id' => $order->id,
                    'party' => 'customer',
                    'type' => 'final',
                    'notes' => self::MARKER.' balance',
                ],
                [
                    'amount' => $rest,
                    'paid_amount' => 0,
                    'remaining_amount' => $rest,
                    'planned_date' => now()->addDays($i + 5)->toDateString(),
                    'status' => 'pending',
                    'counterparty_id' => $order->customer_id,
                ],
            );

            PaymentSchedule::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'order_id' => $order->id,
                    'party' => 'carrier',
                    'type' => 'final',
                    'notes' => self::MARKER.' carrier',
                ],
                [
                    'amount' => $carrierAmount,
                    'paid_amount' => 0,
                    'remaining_amount' => $carrierAmount,
                    'planned_date' => now()->addDays($i + 3)->toDateString(),
                    'status' => 'pending',
                    'counterparty_id' => $order->carrier_id,
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @return array<string, mixed>
     */
    private function onlyExistingColumns(string $table, array $attrs): array
    {
        return array_filter(
            $attrs,
            fn ($key) => Schema::hasColumn($table, $key),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
