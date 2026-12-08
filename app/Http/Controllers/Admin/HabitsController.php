<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A5 Habits: are people keeping it up? Counts and percentages only, never names or amounts.
 * The CSV has one figure per row; how to read it: ../design/habits-data.md.
 */
class HabitsController extends Controller
{
    public function index(Request $request, Api $api): View
    {
        return view('admin.habits', ['h' => $api->json('/admin/habits', $this->filters($request))]);
    }

    public function export(Request $request, Api $api): StreamedResponse
    {
        $filters = $this->filters($request);
        $rows = self::rows($api->json('/admin/habits', $filters));
        $name = 'pocfin-habits-'.now()->format('Y-m-d').collect($filters)->map(fn ($v) => '-'.preg_replace('/[^a-z0-9.]/', '', strtolower($v)))->join('').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['section', 'item', 'month', 'week', 'measure', 'value'], escape: '');
            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'platform' => ['nullable', 'in:ios,android'],
            'version' => ['nullable', 'string', 'max:20'],
        ]));
    }

    /**
     * The report as one figure per row: [section, item, month, week, measure, value].
     * An empty value means "not known yet" (nobody has reached that week, or the figure starts later).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    public static function rows(array $h): array
    {
        $rows = [];
        $add = function (string $section, string $item, ?string $month, ?int $week, string $measure, $value) use (&$rows) {
            $rows[] = [$section, $item, $month ?? '', $week === null ? '' : (string) $week, $measure, $value === null ? '' : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value)];
        };

        $add('about', 'generated_at', null, null, 'time', isset($h['generated_at']) ? Carbon::parse($h['generated_at'])->utc()->format('Y-m-d H:i').' UTC' : null);
        $add('about', 'platform', null, null, 'filter', $h['filters']['platform'] ?? 'all');
        $add('about', 'version', null, null, 'filter', $h['filters']['version'] ?? 'all');
        $add('about', 'timezone', null, null, 'weeks_counted_in', $h['timezone'] ?? 'UTC');

        foreach ($h['tiles'] ?? [] as $tile => $figures) {
            foreach ($figures as $measure => $value) {
                $add('tiles', $tile, null, null, $measure, $value);
            }
        }

        foreach ($h['groups'] ?? [] as $g) {
            $add('groups', 'signed_up', $g['month'], null, 'people', $g['people']);
            foreach ($g['weeks'] as $week => $percent) {
                $add('groups', 'active', $g['month'], (int) $week, 'percent', $percent);
            }
        }

        foreach ($h['curve'] ?? [] as $line) {
            foreach ($line['points'] as $p) {
                $add('curve', 'active', $line['month'], $p['week'], 'percent', $p['percent']);
            }
        }

        $add('onboarding', 'new_accounts', null, null, 'people', $h['onboarding']['people'] ?? 0);
        foreach ($h['onboarding']['steps'] ?? [] as $i => $s) {
            $add('onboarding', $s['key'], null, $i + 1, 'people', $s['people']);
            $add('onboarding', $s['key'], null, $i + 1, 'percent', $s['percent']);
        }
        if ($drop = $h['onboarding']['biggest_drop'] ?? null) {
            $add('onboarding', 'biggest_drop', null, null, 'from', $drop['from']);
            $add('onboarding', 'biggest_drop', null, null, 'to', $drop['to']);
            $add('onboarding', 'biggest_drop', null, null, 'points', $drop['points']);
        }

        $add('features', 'active_budgets', null, null, 'budgets', $h['features']['active_budgets'] ?? 0);
        foreach ($h['features']['items'] ?? [] as $f) {
            $add('features', $f['key'], null, null, 'budgets', $f['budgets']);
            $add('features', $f['key'], null, null, 'percent', $f['percent']);
        }

        foreach ($h['notifications'] ?? [] as $measure => $value) {
            $add('notifications', 'allowed', null, null, $measure, $value);
        }

        foreach (['reminders', 'premium_taps', 'check_ins'] as $later) {
            if (($h[$later] ?? null) === null) {
                $add($later, 'status', null, null, 'note', 'starts with 4.2');
            } else {
                foreach ($h[$later] as $measure => $value) {
                    $add($later, 'all', null, null, $measure, is_array($value) ? json_encode($value) : $value);
                }
            }
        }

        return $rows;
    }
}
