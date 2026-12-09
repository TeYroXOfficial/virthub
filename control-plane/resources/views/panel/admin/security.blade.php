@extends('layouts.panel')

@section('title', __('Bezpieczeństwo węzłów'))

@php
    $Feed = \App\Domain\Security\VulnerabilityFeed::class;
    $roleLabel = ['kernel' => __('Jądro'), 'qemu' => 'QEMU', 'libvirt' => 'libvirt', 'incus' => 'Incus'];
    $tone = ['ok' => 'ok', 'warning' => 'warning', 'critical' => 'critical'];
    $overallLabel = ['ok' => __('chroniony'), 'warning' => __('wymaga uwagi'), 'critical' => __('podatny')];
    $issueTone = ['fixed' => 'ok', 'mitigated' => 'ok', 'not_affected' => 'neutral', 'partial' => 'warning', 'vulnerable' => 'critical', 'unknown' => 'neutral'];
    $issueLabel = [
        'fixed' => __('załatane'), 'mitigated' => __('zablokowane'), 'not_affected' => __('nie dotyczy'),
        'partial' => __('częściowo'), 'vulnerable' => __('podatny'), 'unknown' => __('nieznany'),
    ];
    $canUpdate = auth()->user()->hasPermission('admin.updates');
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ __('Bezpieczeństwo węzłów') }}</h1>
            <p class="lede">{{ __('Ochrona hostów przed ucieczkami z maszyn klientów (PwnEscape, Januscape, Zapscape, ITScape i podobne), stan jądra i podatności procesora.') }}</p>
        </div>
    </div>

    <div class="grid grid-4" style="margin-bottom:16px">
        @foreach ([['critical', __('Podatne'), 'critical'], ['warning', __('Wymagają uwagi'), 'warning'], ['ok', __('Chronione'), 'ok'], ['unknown', __('Bez raportu'), 'neutral']] as [$key, $label, $dot])
            <div class="stat"><div class="stat-label"><i class="dot {{ $dot }}"></i> {{ $label }}</div><div class="stat-value">{{ $summary[$key] }}</div></div>
        @endforeach
    </div>

    @if ($summary['new'] > 0)
        <div class="alert alert-warning" style="margin-bottom:16px">
            {{ trans_choice(':count nowa luka w wirtualizacji (ostatnie 30 dni) dotyczy Twoich węzłów.|:count nowe luki w wirtualizacji (ostatnie 30 dni) dotyczą Twoich węzłów.|:count nowych luk w wirtualizacji (ostatnie 30 dni) dotyczy Twoich węzłów.', $summary['new']) }}
        </div>
    @endif

    <div class="card">
        <h3 class="card-title"><x-icon name="shield" :size="16"/> {{ __('Co robi panel') }}</h3>
        <ul class="plain-list">
            <li>{{ __('Sprawdza, czy działające jądro ma poprawki znanych ucieczek z maszyn. Jeśli tak — zagnieżdżona wirtualizacja jest dozwolona automatycznie; jeśli nie — wyłączona (kvm_intel / kvm_amd nested=0), chyba że włączysz ją przełącznikiem przy węźle.') }}</li>
            <li>{{ __('Maszyny KVM widzą wirtualizację sprzętową (vmx/svm) tylko wtedy, gdy zagnieżdżanie jest na węźle włączone.') }}</li>
            <li>{{ __('Pilnuje EPT/NPT — bez nich KVM używa podatnego shadow MMU dla każdej maszyny.') }}</li>
            <li>{{ __('Instaluje najnowsze jądro, QEMU, libvirt i Incusa z repozytorium i włącza automatyczne poprawki bezpieczeństwa (bez automatycznego restartu).') }}</li>
            <li>{{ __('Kontenery LXC i aplikacje nie mają dostępu do /dev/kvm, więc same nie są drogą do tych ataków.') }}</li>
            <li>{{ __('Co 6 godzin sprawdza wersje jądra, QEMU, libvirt i Incusa na węzłach w bazie luk OSV.dev (Debian, Ubuntu) — nowo ogłoszone CVE pojawiają się tu bez aktualizacji panelu.') }}</li>
        </ul>
        <p class="hint" style="margin:8px 0 0">{{ __('Zabezpieczenia stosuje aktualizacja węzła. Poprawka w jądrze zaczyna działać dopiero po restarcie węzła — zrób go w oknie serwisowym, bo zatrzymuje maszyny klientów.') }}</p>
    </div>

    @forelse ($nodes as $node)
        @php $r = $node->securityReport(); @endphp
        <div class="card" id="node-{{ $node->id }}" data-node="{{ $node->id }}" data-check-url="{{ route('panel.admin.security.check', $node) }}" style="margin-top:16px">
            <div class="dash-head" style="padding:0 0 10px">
                <h3 class="card-title" style="margin:0">
                    <x-icon name="node" :size="16"/>
                    <a href="{{ route('panel.admin.hypervisors.show', $node) }}">{{ $node->name }}</a>
                    @if ($r)
                        @php $o = $overall[$node->id] ?? $r['overall']; @endphp
                        <span class="pill {{ $tone[$o] ?? 'neutral' }}">{{ $overallLabel[$o] ?? $o }}</span>
                    @else
                        <span class="pill neutral">{{ __('brak raportu') }}</span>
                    @endif
                </h3>
                <div class="btn-row">
                    <form method="POST" action="{{ route('panel.admin.security.check', $node) }}" style="margin:0">
                        @csrf
                        <button class="btn btn-sm" type="submit"><x-icon name="refresh" :size="14"/> {{ __('Sprawdź teraz') }}</button>
                    </form>
                    @if ($canUpdate)
                        <form method="POST" action="{{ route('panel.admin.updates.node', $node) }}" style="margin:0"
                              data-confirm="{{ __('Zaktualizować węzeł :name? Aktualizacja zastosuje zabezpieczenia oraz zainstaluje nowe jądro, QEMU i libvirt; maszyny działają dalej.', ['name' => $node->name]) }}">
                            @csrf
                            <button class="btn btn-sm btn-primary" type="submit"><x-icon name="shield" :size="14"/> {{ __('Zastosuj zabezpieczenia') }}</button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($canUpdate)
                <div class="alert alert-info" data-update-box hidden style="margin-bottom:12px"><div data-update-text></div></div>
            @endif

            @if (! $r)
                <p class="muted">{{ __('Agent na tym węźle nie raportuje jeszcze stanu bezpieczeństwa — zaktualizuj węzeł.') }}</p>
            @else
                @if (($r['checked_at'] ?? 0) < now()->subMinutes(30)->getTimestamp())
                    <div class="alert alert-warning" style="margin-bottom:12px"><div>
                        {{ __('Raport jest sprzed :ago — węzeł od tego czasu go nie odświeżył, więc może nie pokazywać obecnego jądra ani pakietów. Kliknij „Sprawdź teraz”; jeśli wyjdzie błąd, agent na węźle nie działa (systemctl status virthub-agent).', ['ago' => \Illuminate\Support\Carbon::createFromTimestamp($r['checked_at'] ?? 0)->diffForHumans(null, true)]) }}
                    </div></div>
                @endif
                <dl class="kv" style="margin-bottom:14px">
                    <dt>{{ __('System') }}</dt><dd>{{ $r['os'] ?? '—' }} · {{ $r['arch'] }} · {{ strtoupper($r['cpu_vendor'] ?? '?') }}</dd>
                    <dt>{{ __('Jądro') }}</dt>
                    <dd class="mono">{{ $r['kernel']['running_kernel'] ?? '—' }}
                        @if ($r['kernel']['required'] ?? false)
                            <span class="pill warning">{{ __('restart → :kernel', ['kernel' => $r['kernel']['newest_kernel'] ?? '?']) }}</span>
                        @endif
                    </dd>
                    @if ($r['kvm_host'])
                        @php
                            $patched = $r['kernel_patched'] ?? null;
                            $nestedOn = $r['kvm']['nested'] ?? null;
                            $policy = $r['nested_policy'] ?? 'auto';
                        @endphp
                        <dt>{{ __('Zagnieżdżona wirtualizacja') }}</dt>
                        <dd>
                            @if ($nestedOn === null) —
                            @else
                                <span class="pill {{ $nestedOn ? ($patched ? 'ok' : 'critical') : 'ok' }}">{{ $nestedOn ? __('włączona') : __('wyłączona') }}</span>
                            @endif
                            <span class="muted">
                                @if ($policy === 'allow')
                                    {{ __('— włączona decyzją administratora') }}
                                @elseif ($patched)
                                    {{ __('— automatycznie: jądro ma poprawki') }}
                                @else
                                    {{ __('— automatycznie: jądro bez poprawek, więc wyłączona') }}
                                @endif
                            </span>
                        </dd>
                        <dt>{{ __('EPT / NPT') }}</dt>
                        <dd>@if ($r['kvm']['tdp'] === null) — @else <span class="pill {{ $r['kvm']['tdp'] ? 'ok' : 'critical' }}">{{ $r['kvm']['tdp'] ? __('włączone') : __('wyłączone') }}</span> @endif</dd>
                    @endif
                    <dt>{{ __('Automatyczne poprawki') }}</dt>
                    <dd>@if ($r['auto_updates'] === null) — @else <span class="pill {{ $r['auto_updates'] ? 'ok' : 'warning' }}">{{ $r['auto_updates'] ? __('włączone') : __('wyłączone') }}</span> @endif</dd>
                    <dt>{{ __('Sprawdzono') }}</dt><dd class="muted">{{ \Illuminate\Support\Carbon::createFromTimestamp($r['checked_at'])->diffForHumans() }}</dd>
                </dl>

                @php
                    $staleIds = collect($r['stale_qemu'] ?? [])->map(fn ($n) => preg_match('/^virthub-(\d+)$/', $n, $m) ? (int) $m[1] : null)->filter();
                    $staleServers = $staleIds->isEmpty() ? collect() : \App\Models\Server::query()->whereIn('id', $staleIds)->orderBy('hostname')->get();
                @endphp
                @if ($staleServers->isNotEmpty())
                    <div class="alert alert-warning" style="margin-bottom:14px"><div>
                        <strong>{{ __('Maszyny na starej wersji QEMU (:count)', ['count' => $staleServers->count()]) }}</strong>
                        <p style="margin:4px 0">{{ __('Wystartowały przed aktualizacją QEMU, więc poprawki jeszcze ich nie chronią. Wyłącz i włącz każdą z nich (restart systemu wewnątrz maszyny nie wystarcza) — najlepiej po uzgodnieniu z klientem.') }}</p>
                        <span>@foreach ($staleServers as $server)<a href="{{ route('panel.servers.show', $server) }}">{{ $server->hostname }}</a>@if (! $loop->last), @endif @endforeach</span>
                    </div></div>
                @endif

                @if ($r['kvm_host'] && auth()->user()->isAdmin())
                    <div class="setting-row nested-box">
                        <div class="setting-text">
                            <h3>{{ __('Zagnieżdżona wirtualizacja dla klientów') }}</h3>
                            @if (($r['kernel_patched'] ?? null) === true)
                                <p class="muted">{{ __('Jądro węzła ma poprawki znanych ucieczek z maszyn — zagnieżdżanie jest włączone automatycznie. Maszyny dostają je po wyłączeniu i włączeniu.') }}</p>
                            @elseif (($r['nested_policy'] ?? 'auto') === 'allow')
                                <p class="muted">{{ __('Włączona mimo braku poprawek w jądrze. Klient z maszyną KVM może próbować uciec do hosta (Januscape, Zapscape).') }}</p>
                            @else
                                <p class="muted">{{ __('Jądro nie ma poprawek, więc zagnieżdżanie jest wyłączone. Włączy się samo po aktualizacji jądra i restarcie węzła. Możesz je włączyć wcześniej na własne ryzyko.') }}</p>
                            @endif
                            @unless ($r['hardener'] ?? false)
                                <p class="hint" style="color:var(--warn)">{{ __('Węzeł nie ma jeszcze usługi zabezpieczeń — zaktualizuj go, żeby przełącznik działał.') }}</p>
                            @endunless
                        </div>
                        @if (($r['kernel_patched'] ?? null) !== true)
                            @if (($r['nested_policy'] ?? 'auto') === 'allow')
                                <form method="POST" action="{{ route('panel.admin.security.nested', $node) }}" style="margin:0">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="policy" value="auto">
                                    <button class="btn" type="submit">{{ __('Wyłącz (tylko na jądrze z poprawkami)') }}</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('panel.admin.security.nested', $node) }}" style="margin:0"
                                      data-confirm="{{ __('Włączyć zagnieżdżoną wirtualizację na :name mimo braku poprawek w jądrze? Klient z maszyną KVM może wtedy przejąć host.', ['name' => $node->name]) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="policy" value="allow">
                                    <input type="hidden" name="confirm" value="1">
                                    <button class="btn btn-danger" type="submit">{{ __('Włącz mimo braku poprawek') }}</button>
                                </form>
                            @endif
                        @endif
                    </div>
                @endif

                <div class="table-wrap">
                    <table>
                        <thead><tr><th>{{ __('Luka') }}</th><th>{{ __('Stan') }}</th><th>{{ __('Szczegóły') }}</th></tr></thead>
                        <tbody>
                        @foreach ($r['issues'] as $issue)
                            <tr>
                                <td class="nowrap"><strong>{{ $issue['name'] }}</strong><div class="hint mono">{{ $issue['id'] }}</div></td>
                                <td><span class="pill {{ $issueTone[$issue['status']] ?? 'neutral' }}">{{ $issueLabel[$issue['status']] ?? $issue['status'] }}</span></td>
                                <td>{{ __($issue['detail']) }}<div class="hint">{{ __($issue['summary']) }}</div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @php $feed = $packages[$node->id]; @endphp
                <h4 style="margin:18px 0 8px">{{ __('Luki w pakietach węzła') }} <span class="muted" style="font-weight:normal">· OSV.dev</span></h4>
                @if (empty($feed['packages']))
                    <p class="muted">{{ __('Agent nie zgłasza jeszcze wersji pakietów — zaktualizuj węzeł.') }}</p>
                @elseif (! $feed['supported'])
                    <p class="muted">{{ __('System węzła nie jest w bazie luk (obsługiwane: Debian, Ubuntu).') }}</p>
                @else
                    @php [$described, $total] = $progress[$node->id]; @endphp
                    @if ($total > 0 && $described < $total)
                        <div class="alert alert-info" style="margin-bottom:10px">
                            {{ __('Pobieranie opisów luk: :done z :total. Pierwsze sprawdzenie trwa kilka minut, kolejne kilka sekund — odśwież stronę.', ['done' => $described, 'total' => $total]) }}
                            <div class="meter" style="max-width:320px; margin-top:6px"><i style="width: {{ round($described / $total * 100) }}%"></i></div>
                        </div>
                    @elseif (collect($feed['packages'])->contains(fn ($p) => ! $p['scanned_at']))
                        <p class="hint">{{ __('Kliknij „Sprawdź teraz” — lista luk pojawi się po kilku sekundach. Bez tego panel sprawdzi węzeł sam w ciągu 10 minut.') }}</p>
                    @endif
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>{{ __('Pakiet') }}</th><th>{{ __('Luka') }}</th><th>{{ __('Stan') }}</th></tr></thead>
                            <tbody>
                            @foreach ($feed['packages'] as $pkg)
                                @if (! $pkg['scanned_at'])
                                    <tr>
                                        <td class="nowrap"><strong>{{ $roleLabel[$pkg['role']] ?? $pkg['role'] }}</strong><div class="hint mono">{{ $pkg['name'] }} {{ $pkg['version'] }}</div></td>
                                        <td colspan="2" class="muted">{{ __('czeka na sprawdzenie') }}</td>
                                    </tr>
                                @elseif ($pkg['relevant']->isEmpty())
                                    <tr>
                                        <td class="nowrap"><strong>{{ $roleLabel[$pkg['role']] ?? $pkg['role'] }}</strong><div class="hint mono">{{ $pkg['name'] }} {{ $pkg['version'] }}</div></td>
                                        <td class="muted">{{ $pkg['role'] === 'kernel' ? __('Brak znanych luk w KVM, vhost i VFIO.') : __('Brak znanych luk.') }}</td>
                                        <td><span class="pill ok">{{ __('ok') }}</span></td>
                                    </tr>
                                @else
                                    @foreach ($pkg['relevant'] as $i => $v)
                                        @php $vuln = $v['vulnerability']; @endphp
                                        @if ($i === 8)
                                            <tr data-more-toggle><td></td><td colspan="2"><button class="btn btn-sm" type="button" onclick="this.closest('tbody').querySelectorAll('[data-more-{{ $node->id }}-{{ $pkg['role'] }}]').forEach(r => r.hidden = false); this.closest('tr').remove()">{{ __('Pokaż wszystkie (:count)', ['count' => $pkg['relevant']->count()]) }}</button></td></tr>
                                        @endif
                                        <tr @if ($i >= 8) hidden data-more-{{ $node->id }}-{{ $pkg['role'] }} @endif>
                                            <td class="nowrap">
                                                @if ($i === 0)
                                                    <strong>{{ $roleLabel[$pkg['role']] ?? $pkg['role'] }}</strong><div class="hint mono">{{ $pkg['name'] }} {{ $pkg['version'] }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                <a class="mono" href="{{ $Feed::trackerUrl($feed['ecosystem'], $vuln->id) }}" target="_blank" rel="noopener">{{ $vuln->id }}</a>
                                                @if ($vuln->escapeName()) <strong>{{ $vuln->escapeName() }}</strong> <span class="pill critical">{{ __('ucieczka z maszyny') }}</span>
                                                @elseif ($vuln->crossesBoundary()) <span class="pill critical plain" title="{{ $vuln->severity }}">{{ __('przekracza granicę gość/host') }}</span> @endif
                                                @if ($vuln->isNew()) <span class="pill warning">{{ __('nowa') }}</span> @endif
                                                @if ($vuln->published_at) <span class="hint">{{ $vuln->published_at->format('d.m.Y') }}</span> @endif
                                                <div class="hint">{{ $vuln->summary ?? __('Opis jeszcze niepobrany.') }}</div>
                                            </td>
                                            <td>
                                                @if ($v['fixed'])
                                                    <span class="pill critical">{{ __('poprawka: :version', ['version' => $v['fixed']]) }}</span>
                                                    <div class="hint">{{ $pkg['role'] === 'kernel' ? __('Zaktualizuj węzeł i zrestartuj go.') : __('Zaktualizuj węzeł.') }}</div>
                                                @else
                                                    <span class="pill warning">{{ $feed['ecosystem'] && str_starts_with($feed['ecosystem'], 'Debian') ? __('brak poprawki') : __('podatna wersja') }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endif
                                @if ($pkg['scanned_at'] && $pkg['other'] > 0)
                                    <tr><td></td><td colspan="2" class="hint">{{ trans_choice(':count inna luka jądra (poza wirtualizacją)|:count inne luki jądra (poza wirtualizacją)|:count innych luk jądra (poza wirtualizacją)', $pkg['other']) }}</td></tr>
                                @endif
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if (! empty($r['findings']))
                    <ul class="finding-list">
                        @foreach ($r['findings'] as $f)
                            <li><span class="pill {{ $f['severity'] === 'critical' ? 'critical' : 'warning' }}">{{ __($f['title']) }}</span> <span class="muted">{{ __($f['detail']) }}</span></li>
                        @endforeach
                    </ul>
                @endif

                @if (! empty($r['cpu_vulnerabilities']))
                    <details class="form-block" style="margin-top:12px">
                        <summary>{{ __('Podatności procesora (:count)', ['count' => count($r['cpu_vulnerabilities'])]) }}</summary>
                        <dl class="kv" style="margin-top:10px; font-size:13px">
                            @foreach ($r['cpu_vulnerabilities'] as $name => $state)
                                <dt class="mono">{{ $name }}</dt>
                                <dd class="{{ str_starts_with($state, 'Vulnerable') ? '' : 'muted' }}" @if (str_starts_with($state, 'Vulnerable')) style="color:var(--critical)" @endif>{{ $state }}</dd>
                            @endforeach
                        </dl>
                    </details>
                @endif
            @endif
        </div>
    @empty
        <div class="card empty" style="margin-top:16px">{{ __('Brak zainstalowanych węzłów.') }}</div>
    @endforelse
    @if ($canUpdate && $nodes->isNotEmpty())
        @push('scripts')
            <script>
                // Postęp „Zastosuj zabezpieczenia” na żywo. Gdy aktualizacja się skończy
                // i agent wstanie, panel sam pobiera świeży raport.
                (function () {
                    const labels = {
                        queued: @js(__('Aktualizacja w kolejce — węzeł zaraz ją podejmie.')),
                        running: @js(__('Trwa aktualizacja: instalacja poprawek jądra i QEMU/libvirt, potem restart agenta…')),
                        unreachable: @js(__('Agent restartuje się po aktualizacji — czekam, aż wstanie…')),
                        stalled: @js(__('Usługa aktualizacji na węźle nie odebrała zlecenia. Zaktualizuj węzeł raz ręcznie (update-node.sh).')),
                        failed: @js(__('Aktualizacja nie powiodła się:')),
                        done: @js(__('Aktualizacja zakończona — pobieram świeży raport…')),
                    };
                    const seen = {};
                    const token = document.querySelector('meta[name="csrf-token"]')?.content;
                    let timer = null;

                    async function refresh() {
                        let data;
                        try {
                            const res = await fetch(@js(route('panel.admin.updates.status')), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                            if (!res.ok) throw new Error(res.status);
                            data = await res.json();
                        } catch (e) {
                            timer = setTimeout(refresh, 10000);
                            return;
                        }
                        let busy = false;
                        for (const node of data.nodes) {
                            const card = document.querySelector(`[data-node="${node.id}"]`);
                            const box = card?.querySelector('[data-update-box]');
                            if (!box) continue;
                            const active = ['queued', 'running'].includes(node.state) || (node.state === 'unreachable' && seen[node.id]);
                            if (active) seen[node.id] = true;
                            busy = busy || active;
                            const show = active || ['stalled', 'failed'].includes(node.state) || (node.state === 'done' && seen[node.id]);
                            box.hidden = !show;
                            box.className = 'alert ' + (['stalled', 'failed'].includes(node.state) ? 'alert-error' : 'alert-info');
                            box.querySelector('[data-update-text]').textContent = (labels[node.state] || '') + (node.state === 'failed' && node.message ? ' ' + node.message : '');
                            if (node.state === 'done' && seen[node.id] && token) {
                                delete seen[node.id];
                                const body = new FormData();
                                body.append('_token', token);
                                await fetch(card.dataset.checkUrl, { method: 'POST', body, credentials: 'same-origin' }).catch(() => {});
                                location.hash = 'node-' + node.id;
                                location.reload();
                                return;
                            }
                        }
                        clearTimeout(timer);
                        timer = setTimeout(refresh, busy ? 3000 : 20000);
                    }

                    refresh();
                })();
            </script>
        @endpush
    @endif
@endsection
