<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless(RoleAccess::canAccessSettingsOverview($user), 403);

        $allSections = [
            [
                'key' => 'users',
                'title' => 'Пользователи',
                'description' => 'Управление учетными записями, статусами и назначением ролей.',
                'href' => route('settings.users.index'),
                'group' => 'Администрирование',
                'icon' => 'users',
                'accent' => 'slate',
            ],
            [
                'key' => 'roles',
                'title' => 'Роли',
                'description' => 'Права, области видимости и системные ограничения по ролям.',
                'href' => route('settings.roles.index'),
                'group' => 'Администрирование',
                'icon' => 'shield',
                'accent' => 'slate',
            ],
            [
                'key' => 'table-presets',
                'title' => 'Управление таблицами',
                'description' => 'Ролевые пресеты колонок таблиц как базовое представление для группы.',
                'href' => route('settings.tables.index'),
                'group' => 'Конфигурация',
                'icon' => 'table',
                'accent' => 'amber',
            ],
            [
                'key' => 'dictionaries',
                'title' => 'Справочники',
                'description' => 'Глобальные классификаторы и списки выбора для карточек, фильтров и отчетов.',
                'href' => route('settings.dictionaries.index'),
                'group' => 'Конфигурация',
                'icon' => 'book-open',
                'accent' => 'amber',
            ],
            [
                'key' => 'templates',
                'title' => 'Печатные формы',
                'description' => 'Печатные формы, шаблоны документов и управление внешними DOCX-формами.',
                'href' => route('settings.templates.index'),
                'group' => 'Конфигурация',
                'icon' => 'files',
                'accent' => 'amber',
            ],
            [
                'key' => 'motivation',
                'title' => 'Мотивация',
                'description' => 'Пороги KPI, множитель bonus в delta и персональные коэффициенты (оклад, бонус).',
                'href' => route('settings.motivation.index'),
                'group' => 'Мотивация',
                'icon' => 'trending-up',
                'accent' => 'emerald',
            ],
            [
                'key' => 'ai-analytics',
                'title' => 'Аналитика AI',
                'description' => 'Частые вопросы ассистенту, слабые ответы и подсказки для Книги продаж.',
                'href' => route('settings.ai-analytics'),
                'group' => 'Администрирование',
                'icon' => 'bot',
                'accent' => 'violet',
            ],
            [
                'key' => 'system',
                'title' => 'Системные',
                'description' => 'Автонумератор заявок и другие системные параметры CRM.',
                'href' => route('settings.system.index'),
                'group' => 'Системные',
                'icon' => 'cog',
                'accent' => 'slate',
            ],
        ];

        $sections = array_values(array_filter($allSections, function (array $section) use ($user): bool {
            return self::shouldShowSettingsSection($user, $section['key']);
        }));

        return Inertia::render('Settings/Index', [
            'sections' => $sections,
        ]);
    }

    public function motivation(Request $request): Response
    {
        abort_unless(RoleAccess::canAccessSettingsMotivation($request->user()), 403);

        return Inertia::render('Settings/Motivation', [
            'sections' => [
                [
                    'key' => 'kpi-settings',
                    'title' => 'Настройки вычетов',
                    'description' => 'Пороги KPI по типу сделки и множитель bonus в формуле delta.',
                    'href' => route('settings.motivation.kpi'),
                    'icon' => 'gauge',
                    'accent' => 'emerald',
                ],
                [
                    'key' => 'salary-settings',
                    'title' => 'Персональные условия',
                    'description' => 'Оклад, бонус и срок действия персональных коэффициентов. Периоды и выплаты — в «Финансы → Зарплата».',
                    'href' => route('settings.motivation.salary'),
                    'icon' => 'wallet',
                    'accent' => 'amber',
                ],
            ],
        ]);
    }

    private static function shouldShowSettingsSection(?User $user, string $key): bool
    {
        if ($user === null) {
            return false;
        }

        if (in_array($key, ['users', 'table-presets', 'dictionaries', 'templates'], true)) {
            return RoleAccess::canAccessSettingsSystem($user);
        }

        if ($key === 'roles') {
            return RoleAccess::canAccessSettingsSystem($user) && $user->isAdmin();
        }

        if ($key === 'ai-analytics') {
            return RoleAccess::canViewAiAnalytics($user);
        }

        if ($key === 'system') {
            return RoleAccess::canAccessSettingsSystem($user);
        }

        if ($key === 'motivation') {
            return RoleAccess::canAccessSettingsMotivation($user);
        }

        return false;
    }
}
