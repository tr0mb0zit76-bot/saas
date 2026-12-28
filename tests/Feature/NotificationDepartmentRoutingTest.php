<?php

namespace Tests\Feature;

use App\Models\Contractor;
use App\Models\ContractorRiskAssessment;
use App\Models\Department;
use App\Models\Order;
use App\Models\Role;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\CabinetInAppNotification;
use App\Services\CabinetNotifier;
use App\Services\Contractor\ContractorLimitApprovalService;
use App\Services\Notifications\NotificationRecipientResolver;
use App\Support\RoleAccess;
use App\Support\TenantContext;
use App\Support\UserDepartmentSync;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotificationDepartmentRoutingTest extends TestCase
{
    #[Test]
    public function contractor_limit_approval_notifies_only_department_supervisor(): void
    {
        $departmentA = Department::query()->where('sort_order', 1)->firstOrFail();
        $departmentB = Department::query()->where('sort_order', 2)->firstOrFail();

        $supervisorA = User::factory()->create();
        UserDepartmentSync::sync($supervisorA, (int) $departmentA->id, [(int) $departmentA->id]);

        $supervisorB = User::factory()->create();
        UserDepartmentSync::sync($supervisorB, (int) $departmentB->id, [(int) $departmentB->id]);

        $manager = User::factory()->create();
        UserDepartmentSync::sync($manager, (int) $departmentA->id, []);

        $contractor = Contractor::query()->create([
            'type' => 'customer',
            'name' => 'ООО Тест',
            'inn' => '7707083893',
            'debt_limit' => 0,
            'is_verified' => false,
        ]);

        $assessment = ContractorRiskAssessment::query()->create([
            'contractor_id' => $contractor->id,
            'model_version' => 'v2',
            'status' => ContractorRiskAssessment::STATUS_PENDING_APPROVAL,
            'submission_reason' => ContractorLimitApprovalService::REASON_LIMIT_ZERO,
            'submitted_by' => $manager->id,
            'submitted_at' => now(),
        ]);

        app(CabinetNotifier::class)->notifyContractorLimitApprovalRequested(
            $contractor,
            $assessment,
            $manager,
        );

        $this->assertSame(1, $supervisorA->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $supervisorB->fresh()->unreadNotifications()->count());
    }

    #[Test]
    public function approval_without_department_approver_falls_back_to_admins_and_supervisors(): void
    {
        $manager = $this->userWithRoles(['manager']);
        $admin = $this->userWithRoles(['admin']);
        $supervisor = $this->userWithRoles(['manager', 'supervisor']);
        $this->userWithRoles(['manager']);

        $resolver = app(NotificationRecipientResolver::class);

        $this->assertEqualsCanonicalizing(
            [$admin->id, $supervisor->id],
            $resolver->approvalRecipientsForUser($manager, $manager)->pluck('id')->all(),
        );

        $order = new Order(['manager_id' => $manager->id]);
        $this->assertEqualsCanonicalizing(
            [$admin->id, $supervisor->id],
            $resolver->approvalRecipientsForOrder($order, $manager)->pluck('id')->all(),
        );

        $signer = User::factory()->create(['has_signing_authority' => true]);
        $this->assertSame(
            [$signer->id],
            $resolver->approvalRecipientsForOrder($order, $manager)->pluck('id')->all(),
        );
    }

    #[Test]
    public function sla_escalation_runs_per_tenant_without_tenant_context(): void
    {
        $tenantA = TenantContext::get();
        $adminA = $this->userWithRoles(['manager', 'admin']);
        $taskA = $this->overdueTask($this->userWithRoles(['manager']));

        $tenantB = Tenant::query()->create(['slug' => 'sla-b', 'name' => 'SLA B', 'status' => 'active', 'plan' => 'start']);
        [$adminB, $taskB] = TenantContext::runAs($tenantB, fn (): array => [
            $this->userWithRoles(['supervisor']),
            $this->overdueTask($this->userWithRoles(['manager'])),
        ]);

        TenantContext::clear();
        Artisan::call('tasks:escalate-breached-sla');

        foreach ([[$tenantA, $adminA, $taskA], [$tenantB, $adminB, $taskB]] as [$tenant, $admin, $task]) {
            TenantContext::runAs($tenant, function () use ($admin, $task): void {
                $notifications = $admin->fresh()->unreadNotifications()->get();

                $this->assertCount(1, $notifications);
                $this->assertSame('task_sla_breached', $notifications[0]->data['kind']);
                $this->assertSame($task->id, $notifications[0]->data['payload']['task_id']);
                $this->assertNotNull($task->fresh()->sla_escalated_at);
            });
        }
    }

    /**
     * @param  list<string>  $names
     */
    private function userWithRoles(array $names): User
    {
        $user = User::factory()->create(['is_active' => true]);
        RoleAccess::syncUserRoles($user, array_map(
            fn (string $name): int => Role::query()->firstOrCreate(['name' => $name], ['display_name' => $name])->id,
            $names,
        ));

        return $user;
    }

    private function overdueTask(User $responsible): Task
    {
        return Task::query()->create([
            'number' => 'TSK-SLA-'.$responsible->id,
            'title' => 'SLA',
            'status' => 'new',
            'priority' => 'high',
            'responsible_id' => $responsible->id,
            'created_by' => $responsible->id,
            'sla_deadline_at' => now()->subHour(),
        ]);
    }

    #[Test]
    public function cabinet_notification_uses_database_channel_only(): void
    {
        $notification = new CabinetInAppNotification(
            'contractor_limit_approval',
            'Согласование',
            'Текст',
            '/contractors/1',
            [],
        );

        $channels = $notification->via(User::factory()->create());

        $this->assertSame(['database'], $channels);
    }

    #[Test]
    public function task_notification_uses_database_channel_only(): void
    {
        $notification = new CabinetInAppNotification(
            'task_assigned',
            'Задача',
            'Текст',
            '/tasks',
            [],
        );

        $channels = $notification->via(User::factory()->create());

        $this->assertSame(['database'], $channels);
    }
}
