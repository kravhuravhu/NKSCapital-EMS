@props(['user'])

@php
    $userRoles = $user->getRoleNames()->toArray();

    if (! empty($user->role) && ! in_array($user->role, $userRoles, true)) {
        $userRoles[] = $user->role;
    }

    if (in_array('operational_manager', $userRoles, true) && ! in_array('director', $userRoles, true)) {
        $userRoles[] = 'director';
    }

    if (in_array('director', $userRoles, true) && ! in_array('operational_manager', $userRoles, true)) {
        $userRoles[] = 'operational_manager';
    }

    $badges = \App\Support\PortalBadges::for($user);
    $groups = config('portal-nav.groups', []);

    $dashboardRoute = \App\Support\RouteRole::dashboardRouteForUser($user);

    $visibleGroups = [];
    foreach ($groups as $group) {
        $visibleItems = [];
        foreach ($group['items'] as $item) {
            if (! array_intersect($userRoles, $item['roles'] ?? [])) {
                continue;
            }
            if (! empty($item['requires_employee_type']) && ! in_array($user->employee_type, ['ps', 'pr'], true)) {
                continue;
            }
            $visibleItems[] = $item;
        }
        if (! empty($visibleItems)) {
            $visibleGroups[] = array_merge($group, ['items' => $visibleItems]);
        }
    }

    // Employees only: split "My Workspace" into categories separated by dividers.
    // Managers, directors, recruiters and admins keep the flat list they have today.
    $isEmployeeOnly = \App\Support\RouteRole::groupForUser($user) === 'employee';

    $employeeSections = [
        'overview' => ['label' => 'Overview',        'routes' => ['portal.dashboard', 'portal.employee.dashboard', 'portal.employee.notifications']],
        'time'     => ['label' => 'Time & Leave',    'routes' => ['portal.employee.timesheet', 'portal.employee.timesheet-history', 'portal.employee.leave']],
        'work'     => ['label' => 'Work & Resources', 'routes' => ['portal.employee.projects', 'portal.employee.assets', 'portal.employee.documents']],
        'account'  => ['label' => 'My Account',      'routes' => ['portal.employee.profile', 'portal.employee.security', 'portal.security']],
    ];

    if ($isEmployeeOnly) {
        foreach ($visibleGroups as $gi => $group) {
            $isWorkspace = collect($group['items'])->contains(
                fn ($item) => str_starts_with($item['route'], 'portal.employee.') || $item['route'] === 'portal.dashboard'
            );

            if (! $isWorkspace) {
                continue;
            }

            $sections = [];
            $placed = [];
            foreach ($employeeSections as $key => $def) {
                $items = array_values(array_filter($group['items'], fn ($item) => in_array($item['route'], $def['routes'], true)));
                if ($items) {
                    $sections[] = ['key' => $key, 'label' => $def['label'], 'items' => $items];
                    foreach ($items as $item) { $placed[] = $item['route']; }
                }
            }

            $rest = array_values(array_filter($group['items'], fn ($item) => ! in_array($item['route'], $placed, true)));
            if ($rest) {
                $sections[] = ['key' => 'more', 'label' => 'More', 'items' => $rest];
            }

            $visibleGroups[$gi]['sections'] = $sections;
        }
    }
@endphp

<aside class="nks-sidebar"
       id="nks-sidebar"
       :class="{ 'is-collapsed': compact, 'is-mobile-open': mobileOpen }"
       aria-label="Primary navigation">

    <div class="nks-sidebar-brand">
        <div class="nks-sidebar-logo">
            <span class="nks-logo-mark" aria-hidden="true">NKS</span>
            <span class="nks-brand-name">CAPITAL</span>
        </div>
        <div class="nks-sidebar-app-name">
            Employee Management System
        </div>
    </div>

    <nav class="nks-sidebar-nav">
        @foreach ($visibleGroups as $group)
            <div class="nks-nav-group" x-data="{ open: true }" :class="{ 'is-closed': !open }">
                <button type="button"
                        class="nks-nav-group-label"
                        @click="open = !open"
                        :aria-expanded="open.toString()">
                    <span>{{ $group['label'] }}</span>
                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                </button>

                <div class="nks-nav-items" x-show="open" x-cloak>
                    @php
                        $renderSections = $group['sections'] ?? [['key' => null, 'label' => null, 'items' => $group['items']]];
                    @endphp

                    @foreach ($renderSections as $section)
                        @if ($section['label'])
                            <div class="nks-nav-section {{ $loop->first ? 'is-first' : '' }}" role="presentation">
                                <span class="nks-nav-section-label">{{ $section['label'] }}</span>
                            </div>
                        @endif

                        @foreach ($section['items'] as $item)
                            @php
                                $active = $item['route'] === 'portal.dashboard'
                                    ? request()->routeIs('portal.dashboard', $dashboardRoute)
                                    : request()->routeIs($item['route']);
                                $badge = isset($item['badge']) ? ($badges[$item['badge']] ?? 0) : 0;
                            @endphp

                            <a href="{{ route($item['route']) }}"
                               class="nks-nav-item {{ $active ? 'is-active' : '' }}"
                               @if ($active) aria-current="page" @endif
                               wire:navigate>
                                <i class="{{ $item['icon'] }} nks-nav-icon" aria-hidden="true"></i>
                                <span class="nks-nav-label">{{ $item['label'] }}</span>
                                @if ($badge > 0)
                                    <span class="nks-nav-badge" aria-label="{{ $item['badge'] === 'notifications' ? $badge . ' unread notifications' : $badge . ' pending' }}">{{ $badge }}</span>
                                @endif
                                <span class="nks-nav-tooltip">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>

    <div class="nks-sidebar-footer">
        <button type="button"
                class="nks-collapse-btn"
                @click="toggleCollapsed()"
                aria-label="Toggle sidebar">
            <i class="fa-solid fa-angles-left" aria-hidden="true"></i>
            <span>Collapse</span>
        </button>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nks-logout-btn">
                <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
                <span>Log out</span>
            </button>
        </form>
    </div>
</aside>
