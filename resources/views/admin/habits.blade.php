@php
    $filters = $h['filters'] ?? ['platform' => null, 'version' => null];
    $tiles = $h['tiles'] ?? [];
    $pc = fn ($v) => $v === null ? '—' : $v.'%';
    $month = fn ($m) => \Illuminate\Support\Carbon::parse($m.'-01')->format('F Y');
    $people = fn ($n) => number_format($n).' '.($n === 1 ? 'person' : 'people');

    // Heat colours for the new-user groups: darker means more of the group still active.
    $heat = fn ($v) => match (true) {
        $v === null => 'text-slate',
        $v >= 60 => 'bg-teal text-white',
        $v >= 40 => 'bg-mint text-on-mint',
        $v >= 20 => 'bg-mint-light text-ink',
        $v >= 10 => 'bg-tint text-ink',
        default => 'bg-tint-soft text-ink',
    };

    $week = $tiles['active_this_week'] ?? ['budgets' => 0, 'last_week_same_point' => 0, 'change_percent' => null];
    $change = $week['change_percent'];
    $tileList = [
        ['Got going in week 1', $pc($tiles['activation']['percent'] ?? null), 'Allocated once and added 3 things · of '.$people($tiles['activation']['people'] ?? 0)],
        ['Active this week', number_format($week['budgets']), 'Budgets'.($change === null ? ', none to compare last week' : ', '.($change >= 0 ? 'up ' : 'down ').abs($change).'% on last week')],
        ['Still active at week 12', $pc($tiles['week_12']['percent'] ?? null), 'Of '.$people($tiles['week_12']['people'] ?? 0).' who signed up 3 to 6 months ago'],
        ['Came back', $pc($tiles['comebacks']['percent'] ?? null), 'Quiet 2+ weeks, back within 4 · '.number_format($tiles['comebacks']['gaps'] ?? 0).' quiet spells'],
    ];

    $stepNames = ['account' => 'Account made', 'verified' => 'Email verified', 'budget' => 'Budget made', 'income' => 'First income added', 'envelopes' => 'Envelopes picked', 'amounts' => 'Budgeted amounts set', 'filled' => 'Envelopes filled'];
    $featureNames = ['accounts' => 'Accounts', 'goals' => 'Goals', 'plans' => 'Envelope plans', 'joint' => 'Joint budgets', 'automatic' => 'Automatic payments', 'investments' => 'Investments', 'calculations' => 'Saved calculations', 'notes' => 'Notes'];
    $drop = $h['onboarding']['biggest_drop'] ?? null;

    // Weeks 1 to 12 chart: x from week, y from percent (0% at the bottom, 100% at the top).
    $x = fn ($w) => 60 + ($w - 1) * 60;
    $y = fn ($p) => 230 - $p * 2;
    $lineColours = ['stroke-navy', 'stroke-teal', 'stroke-amber'];
    $dotColours = ['bg-navy', 'bg-teal', 'bg-amber'];

    $notes = $h['notifications'] ?? ['people' => 0, 'percent' => null, 'ios' => null, 'android' => null];
    $link = fn (array $change) => route('admin.habits', array_filter(array_merge($filters, $change)));
@endphp
<x-layouts.app title="Habits" :admin="true">
    <header>
        @include('admin.badge')
        <h1 class="h1 mt-1.5">Habits</h1>
        <p class="sub mt-0.5">Are people keeping it up? Counts and percentages only, never names or amounts.</p>
    </header>

    <div class="flex flex-wrap items-center gap-2.5">
        <div role="group" aria-label="Phone" class="flex flex-wrap gap-1.5">
            @foreach (['' => 'All phones', 'ios' => 'iPhone', 'android' => 'Android'] as $key => $label)
                @php $on = ($filters['platform'] ?? '') === $key; @endphp
                <a href="{{ $link(['platform' => $key ?: null]) }}" aria-current="{{ $on ? 'true' : 'false' }}" class="pill {{ $on ? 'pill-on' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.habits') }}" class="flex items-center gap-2">
            @if ($filters['platform'] ?? null)<input type="hidden" name="platform" value="{{ $filters['platform'] }}">@endif
            <label for="version" class="text-[14.5px] font-bold text-slate">App version</label>
            <select id="version" name="version" data-autosubmit class="h-10 rounded-xl bg-white px-3 text-[14.5px] font-bold shadow-[inset_0_0_0_1.5px_#E7EAEA]">
                <option value="">Any</option>
                @foreach ($h['versions'] ?? [] as $v)
                    <option value="{{ $v }}" @selected(($filters['version'] ?? null) === $v)>{{ $v }}</option>
                @endforeach
            </select>
            <noscript><button class="pill">Show</button></noscript>
        </form>
        <a href="{{ route('admin.habits.export', array_filter($filters)) }}" class="pill ml-auto gap-2" download><x-icon name="download" :size="16"/>Download CSV</a>
    </div>

    <section aria-label="Summary" class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($tileList as [$label, $value, $note])
            <div class="rounded-3xl bg-white p-5">
                <div class="text-[14px] font-bold text-slate">{{ $label }}</div>
                <div class="mt-1.5 text-[34px] leading-none font-extrabold tracking-[-0.02em] tabular-nums">{{ $value }}</div>
                <div class="mt-2 text-[13px] font-medium text-slate">{{ $note }}</div>
            </div>
        @endforeach
    </section>

    <section aria-labelledby="groups-title" class="rounded-3xl bg-white pt-5 pb-1.5">
        <div class="px-6 pb-3.5">
            <h2 id="groups-title" class="text-[18px] font-extrabold">New-user groups</h2>
            <p class="text-[14px] text-slate">Share of each sign-up month still active in that week</p>
        </div>
        <div class="overflow-x-auto">
            <table class="table min-w-[720px]">
                <thead><tr><th scope="col">Signed up</th><th scope="col" class="r">People</th>@foreach ([1, 4, 13, 26, 52] as $w)<th scope="col" class="text-center">Week {{ $w }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse (array_reverse($h['groups'] ?? []) as $g)
                        <tr>
                            <td class="font-bold">{{ $month($g['month']) }}</td>
                            <td class="r tabular-nums">{{ number_format($g['people']) }}</td>
                            @foreach ([1, 4, 13, 26, 52] as $w)
                                @php $v = $g['weeks'][$w] ?? null; @endphp
                                <td class="text-center"><span class="inline-grid h-8 min-w-16 place-items-center rounded-lg px-2 tabular-nums {{ $heat($v) }}">{{ $pc($v) }}</span></td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-slate">Nobody has signed up with these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="px-6 py-3.5 text-[13px] font-medium text-slate">Active means they recorded, moved or allocated money that week, or finished a check-in (from 4.2). Opening the app doesn't count. What to look for: the numbers flattening after week 4.</p>
    </section>

    <section aria-labelledby="curve-title" class="rounded-3xl bg-white p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 id="curve-title" class="text-[18px] font-extrabold">Weeks 1 to 12, by sign-up month</h2>
            <div class="flex flex-wrap gap-4">
                @foreach ($h['curve'] ?? [] as $i => $line)
                    <span class="inline-flex items-center gap-2 text-[14px] font-bold"><span class="size-2.5 rounded-full {{ $dotColours[$i % 3] }}"></span>{{ \Illuminate\Support\Carbon::parse($line['month'].'-01')->format('F') }}</span>
                @endforeach
            </div>
        </div>
        @if (empty($h['curve']))
            <p class="mt-3 text-[14.5px] text-slate">No sign-ups in the last three months with these filters.</p>
        @else
            @php
                $hoverLines = collect($h['curve'])->values()->map(fn ($line, $i) => [
                    'label' => \Illuminate\Support\Carbon::parse($line['month'].'-01')->format('F'),
                    'dot' => $dotColours[$i % 3],
                    'points' => collect($line['points'])->pluck('percent', 'week'),
                ]);
            @endphp
            <div class="relative mt-3" data-habits-chart data-lines="{{ $hoverLines->toJson() }}">
                <svg viewBox="0 0 760 260" class="w-full cursor-crosshair touch-none" role="img" tabindex="0" aria-label="Share of each of the last three sign-up months active in weeks 1 to 12. Hover, or use the arrow keys, to read a week.">
                    @foreach ([0, 25, 50, 75, 100] as $p)
                        <line x1="60" x2="720" y1="{{ $y($p) }}" y2="{{ $y($p) }}" class="stroke-line" stroke-width="1"/>
                        <text x="48" y="{{ $y($p) + 4 }}" text-anchor="end" class="fill-slate text-[12px] font-bold">{{ $p }}%</text>
                    @endforeach
                    @foreach ([1, 6, 12] as $w)
                        <text x="{{ $x($w) }}" y="254" text-anchor="middle" class="fill-slate text-[12px] font-bold">Week {{ $w }}</text>
                    @endforeach
                    <line data-guide x1="0" x2="0" y1="{{ $y(100) }}" y2="{{ $y(0) }}" class="invisible stroke-line-strong" stroke-width="1.5" stroke-dasharray="4 4"/>
                    @foreach ($h['curve'] as $i => $line)
                        <polyline fill="none" stroke-width="3" stroke-linejoin="round" stroke-linecap="round" class="{{ $lineColours[$i % 3] }}"
                            points="{{ collect($line['points'])->map(fn ($pt) => $x($pt['week']).','.$y($pt['percent']))->join(' ') }}"/>
                    @endforeach
                    @foreach ($h['curve'] as $i => $line)
                        <circle data-dot="{{ $i }}" r="5" cx="0" cy="0" stroke-width="2.5" class="invisible fill-white {{ $lineColours[$i % 3] }}"/>
                    @endforeach
                </svg>
                <div data-tip role="status" aria-live="polite" class="pointer-events-none invisible absolute top-0 min-w-[150px] rounded-2xl bg-ink px-3.5 py-2.5 text-[13.5px] font-bold text-white shadow-lg"></div>
            </div>
        @endif
    </section>

    <div class="grid gap-3.5 lg:grid-cols-2">
        <section aria-labelledby="onboarding-title" class="rounded-3xl bg-white p-6">
            <h2 id="onboarding-title" class="text-[18px] font-extrabold">Where onboarding loses people</h2>
            <p class="text-[14px] text-slate">New accounts in the last 90 days that reached each step · {{ $people($h['onboarding']['people'] ?? 0) }}</p>
            <div class="mt-4 flex flex-col gap-3">
                @foreach ($h['onboarding']['steps'] ?? [] as $s)
                    @php $hot = $drop && $drop['to'] === $s['key']; @endphp
                    <div>
                        <div class="flex justify-between text-[14.5px] font-bold"><span>{{ $stepNames[$s['key']] ?? $s['key'] }}</span><span class="tabular-nums">{{ $pc($s['percent']) }}</span></div>
                        <div class="mt-1.5 h-2.5 rounded-full bg-canvas"><div class="h-full rounded-full {{ $hot ? 'bg-amber' : 'bg-teal' }}" style="width: {{ (int) ($s['percent'] ?? 0) }}%"></div></div>
                    </div>
                @endforeach
            </div>
            @if ($drop)
                <p class="mt-4 rounded-2xl bg-amber-tint px-4 py-3 text-[14px] font-bold text-amber-ink">Biggest drop: {{ $stepNames[$drop['from']] ?? $drop['from'] }} → {{ $stepNames[$drop['to']] ?? $drop['to'] }}, {{ $drop['points'] }} points</p>
            @endif
        </section>

        <section aria-labelledby="features-title" class="rounded-3xl bg-white p-6">
            <h2 id="features-title" class="text-[18px] font-extrabold">Features in use</h2>
            <p class="text-[14px] text-slate">Share of budgets active in the last 30 days that use each · {{ number_format($h['features']['active_budgets'] ?? 0) }} budgets</p>
            <div class="mt-4 flex flex-col gap-3">
                @foreach ($h['features']['items'] ?? [] as $f)
                    <div>
                        <div class="flex justify-between text-[14.5px] font-bold"><span>{{ $featureNames[$f['key']] ?? $f['key'] }}</span><span class="tabular-nums">{{ $pc($f['percent']) }}</span></div>
                        <div class="mt-1.5 h-2.5 rounded-full bg-canvas"><div class="h-full rounded-full bg-teal" style="width: {{ (int) ($f['percent'] ?? 0) }}%"></div></div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section aria-label="Notifications and Premium" class="grid gap-3.5 lg:grid-cols-3">
        <div class="rounded-3xl bg-white p-5">
            <div class="text-[14px] font-bold text-slate">Notifications allowed</div>
            <div class="mt-1.5 text-[34px] leading-none font-extrabold tabular-nums">{{ $pc($notes['percent']) }}</div>
            <div class="mt-2 text-[14px] font-bold">iPhone {{ $pc($notes['ios']) }} · Android {{ $pc($notes['android']) }}</div>
            <div class="mt-1 text-[13px] font-medium text-slate">Of {{ $people($notes['people']) }} active in the last 30 days</div>
        </div>
        <div class="rounded-3xl bg-white p-5">
            <div class="text-[14px] font-bold text-slate">Reminder led to action</div>
            <div class="mt-1.5 text-[22px] font-extrabold">{{ $h['reminders'] === null ? 'Starts with 4.2' : $pc($h['reminders']['percent'] ?? null) }}</div>
            <div class="mt-2 text-[13px] font-medium text-slate">Share of weekly reminders followed by a money action or a finished check-in within 24 hours.</div>
        </div>
        <div class="rounded-3xl bg-white p-5">
            <div class="text-[14px] font-bold text-slate">Taps on Premium features</div>
            <div class="mt-1.5 text-[22px] font-extrabold">Starts with 4.2</div>
            <div class="mt-2 text-[13px] font-medium text-slate">Which locked feature people reach for most, to lead with it on the Premium page.</div>
        </div>
    </section>

    <section aria-labelledby="checkin-title" class="rounded-3xl bg-white p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 id="checkin-title" class="text-[18px] font-extrabold">The weekly check-in</h2>
            <span class="chip bg-canvas text-slate">Shows once 4.2 is out</span>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([['Habit setup', 'Finished vs skipped'], ['Check-ins', 'Started vs finished'], ['Weeks kept by a check-in alone', 'Share of counted weeks'], ['Most picked', 'Day and time']] as [$label, $note])
                <div class="rounded-2xl border border-dashed border-line-strong p-4">
                    <div class="text-[14.5px] font-bold">{{ $label }}</div>
                    <div class="text-[13px] font-medium text-slate">{{ $note }}</div>
                </div>
            @endforeach
        </div>
    </section>

    <p class="text-[13px] font-medium text-slate">Weeks count from each person's sign-up day, in UTC. Worked out {{ \Illuminate\Support\Carbon::parse($h["generated_at"] ?? "now")->setTimezone(session("timezone", "Africa/Johannesburg"))->format("j M Y, H:i") }}.</p>
</x-layouts.app>
