<?php

namespace App\Support;

class Access
{
    public const GROUPS = [
        'Student desk' => [
            'desk.tasks' => ['Daily tasks', 'Calls, follow-ups and visits for today'],
            'desk.leads' => ['Leads', 'Open student files, notes, admit and new enquiries'],
            'desk.followups' => ['Follow-ups', 'Callbacks and reminders that still need a person'],
            'desk.calls' => ['Call history', 'AI and staff calls'],
            'desk.visits' => ['Campus visits', 'Scheduled visits to the college'],
            'desk.messages' => ['WhatsApp', 'Messages queued after a call'],
            'desk.morning' => ['Morning briefing', 'Overnight calls ready for the team'],
        ],
        'College' => [
            'admin.panel' => ['Admin desk', 'Team, campaigns, settings and admission data'],
            'admin.team' => ['Team', 'Counsellors, pending requests and desk logins'],
            'admin.allocate' => ['Assign leads', 'Give open files to a counsellor'],
            'admin.campaigns' => ['Campaigns', 'Start or pause automatic calling'],
            'admin.import' => ['CSV import', 'Bring in leads from a portal file'],
        ],
        'Setup' => [
            'admin.settings' => ['College settings', 'Calling hours, college name and targets'],
            'admin.knowledge' => ['Knowledge', 'Fees, eligibility and answers the agent may say'],
            'admin.lab' => ['Voice lab', 'Practice the agent in the browser'],
            'admin.permissions' => ['Access', 'Roles and permissions for each login'],
        ],
    ];

    public const COUNSELLOR = [
        'desk.tasks',
        'desk.leads',
        'desk.followups',
        'desk.calls',
        'desk.visits',
        'desk.messages',
        'desk.morning',
    ];

    public const NAV = [
        '/employee' => 'desk.tasks',
        '/employee/leads' => 'desk.leads',
        '/employee/history' => 'desk.leads',
        '/employee/follow-ups' => 'desk.followups',
        '/employee/reminders' => 'desk.followups',
        '/employee/calls' => 'desk.calls',
        '/employee/visits' => 'desk.visits',
        '/employee/messages' => 'desk.messages',
        '/employee/morning' => 'desk.morning',
        '/admin' => 'admin.panel',
        '/admin/employees' => 'admin.team',
        '/admin/allocation' => 'admin.allocate',
        '/admin/campaigns' => 'admin.campaigns',
        '/admin/import' => 'admin.import',
        '/admin/settings' => 'admin.settings',
        '/admin/knowledge' => 'admin.knowledge',
        '/admin/lab' => 'admin.lab',
        '/admin/permissions' => 'admin.permissions',
    ];

    public static function pagesByKey(): array
    {
        $map = [];
        foreach (self::NAV as $path => $key) {
            $map[$key][] = $path;
        }

        return $map;
    }

    public static function allKeys(): array
    {
        $keys = [];
        foreach (self::GROUPS as $items) {
            $keys = array_merge($keys, array_keys($items));
        }

        return $keys;
    }

    public static function defaults(string $role): array
    {
        return $role === 'ADMIN' ? self::allKeys() : self::COUNSELLOR;
    }

    public static function locked(): array
    {
        return ['admin.permissions'];
    }

    public static function label(string $key): string
    {
        foreach (self::GROUPS as $items) {
            if (isset($items[$key])) {
                return $items[$key][0];
            }
        }

        return $key;
    }
}
