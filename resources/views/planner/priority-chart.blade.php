@php
    $chartUid = $priorityFilterId ?? 'default';
    $itemsCollection = collect($priorityMap['items'] ?? []);
    $currentSem = max(1, (int) ($m->semester ?? 1));
    $roadmapTarget = (int) ($roadmap?->target_lulus ?? 8);
    $batasSem = (int) ($m->prodi->batas_semester ?? 14);
    $maxSem = min($batasSem, max(8, $currentSem, $roadmapTarget, (int) ($itemsCollection->max('semester') ?? 8)));
    $roadmapDetails = collect($roadmap?->details ?? []);

    // Data 1: Progres Studi yang Sudah & Sedang Dijalani (Smt 1 s.d. Smt Aktif)
    $progressTimeline = [];
    for ($s = 1; $s <= $currentSem; $s++) {
        $semCourses = $itemsCollection->where('semester', $s)->values();
        $lulusSks = (int) $semCourses->where('status', 'passed')->sum('sks');
        $paketSks = (int) $semCourses->where('required', true)->sum('sks');
        $sks = $s < $currentSem ? $lulusSks : ($lulusSks > 0 ? $lulusSks : $paketSks);

        $progressTimeline[] = [
            'semester' => $s,
            'label' => 'Smt ' . $s,
            'sks' => $sks,
            'is_current' => $s === $currentSem,
        ];
    }

    // Data 2: Peta Rencana Kurikulum & Hasil Smart Study Planner (Smt 1 s.d. Target Lulus)
    $planTimeline = [];
    for ($s = 1; $s <= $maxSem; $s++) {
        $semCourses = $itemsCollection->where('semester', $s)->values();
        $wajibSks = (int) $semCourses->where('required', true)->sum('sks');
        $pilihanSks = (int) $semCourses->where('required', false)->sum('sks');
        $lulusSks = (int) $semCourses->where('status', 'passed')->sum('sks');

        // Prioritas 1: Ambil langsung dari hasil Smart Study Planner (SSP) jika mahasiswa sudah membuat roadmap
        $rmCourses = $roadmapDetails->where('semester_target', $s);
        $rmSks = (int) $rmCourses->sum(fn ($d) => (int) ($d->mataKuliah?->sks ?? 0));

        if ($rmSks > 0) {
            $plannedSks = $rmSks;
        } elseif ($s > 8) {
            $plannedSks = $s === $currentSem ? max(0, (int) ($summary['remaining'] ?? 0)) : 0;
        } else {
            $plannedSks = min(24, $wajibSks + ($s >= 5 && $s <= 7 ? min(6, $pilihanSks) : $pilihanSks));
        }

        $planTimeline[] = [
            'semester' => $s,
            'label' => 'Smt ' . $s,
            'planned_sks' => $plannedSks,
            'wajib_sks' => $wajibSks,
            'lulus_sks' => $lulusSks,
            'is_current' => $s === $currentSem,
            'is_graduation' => $s === max(8, $roadmapTarget),
        ];
    }

    $sortedCourses = $itemsCollection
        ->sort(fn ($a, $b) => ($a['semester'] <=> $b['semester']) ?: ($b['required'] <=> $a['required']))
        ->values();

    $maxY = 24;
    $svgH = 210;
    $padL = 42;
    $padR = 28;
    $padT = 26;
    $padB = 38;
    $plotH = $svgH - $padT - $padB;
    $baseY = $padT + $plotH;

    // Koordinat SVG 1 (Progres Studi)
    $svgW1 = max(420, count($progressTimeline) * 110);
    $plotW1 = $svgW1 - $padL - $padR;
    $stepX1 = count($progressTimeline) > 1 ? $plotW1 / (count($progressTimeline) - 1) : 0;
    $progPts = [];
    foreach ($progressTimeline as $i => $pt) {
        $x = count($progressTimeline) === 1 ? round($svgW1 / 2, 1) : round($padL + ($i * $stepX1), 1);
        $y = round($padT + $plotH - ((min($maxY, $pt['sks']) / $maxY) * $plotH), 1);
        $progressTimeline[$i]['x'] = $x;
        $progressTimeline[$i]['y'] = $y;
        $progPts[] = $x . ',' . $y;
    }

    // Koordinat SVG 2 (Peta Rencana Lulus)
    $svgW2 = max(720, count($planTimeline) * 86);
    $plotW2 = $svgW2 - $padL - $padR;
    $stepX2 = count($planTimeline) > 1 ? $plotW2 / (count($planTimeline) - 1) : $plotW2;
    $planPts = [];
    foreach ($planTimeline as $i => $pt) {
        $x = round($padL + ($i * $stepX2), 1);
        $y = round($padT + $plotH - ((min($maxY, $pt['planned_sks']) / $maxY) * $plotH), 1);
        $planTimeline[$i]['x'] = $x;
        $planTimeline[$i]['y'] = $y;
        $planPts[] = $x . ',' . $y;
    }
    $planArea = ($planTimeline[0]['x'] ?? $padL) . ',' . $baseY . ' ' . implode(' ', $planPts) . ' ' . ($planTimeline[count($planTimeline) - 1]['x'] ?? ($svgW2 - $padR)) . ',' . $baseY;
@endphp

<div style="display:grid;gap:1.25rem;">
    {{-- DIAGRAM 1: PROGRES STUDI (SEMESTER YANG DIJALANI) --}}
    <section class="panel panel-body" aria-labelledby="progress-chart-title-{{ $chartUid }}">
        <div class="split priority-heading">
            <div>
                <h2 id="progress-chart-title-{{ $chartUid }}">Progres Beban Studi (Semester 1{{ $currentSem > 1 ? ' – ' . $currentSem : '' }})</h2>
                <p class="muted">Menampilkan SKS yang telah lulus dan beban aktif pada semester yang sedang Anda jalani saat ini.</p>
            </div>
            <span class="badge" style="background:#ede9fe;color:#5b21b6;border:1px solid #ddd6fe;">Posisi: Semester {{ $currentSem }}</span>
        </div>

        <div style="width:100%;overflow-x:auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:.75rem;margin-top:.75rem;">
            <svg viewBox="0 0 {{ $svgW1 }} {{ $svgH }}" style="width:100%;max-height:220px;display:block;overflow:visible;" role="img" aria-label="Grafik progres SKS semester 1 sampai {{ $currentSem }}">
                @foreach([0, 8, 16, 24] as $tick)
                    @php
                        $gy = round($padT + $plotH - (($tick / $maxY) * $plotH), 1);
                    @endphp
                    <line x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $svgW1 - $padR }}" y2="{{ $gy }}" stroke="{{ $tick === 0 ? '#cbd5e1' : '#f1f5f9' }}" stroke-width="1.2" />
                    <text x="{{ $padL - 8 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="11" fill="#94a3b8" font-weight="600">{{ $tick }}</text>
                @endforeach

                @if(count($progPts) > 1)
                    <polyline fill="none" stroke="#7c3aed" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" points="{{ implode(' ', $progPts) }}" />
                @endif

                @foreach($progressTimeline as $pt)
                    <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="6.5" fill="{{ $pt['is_current'] ? '#7c3aed' : '#10b981' }}" stroke="#ffffff" stroke-width="2" />
                    <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 11 }}" text-anchor="middle" font-size="11.5" fill="#1e293b" font-weight="700">{{ $pt['sks'] }} SKS</text>
                    <text x="{{ $pt['x'] }}" y="{{ $baseY + 18 }}" text-anchor="middle" font-size="11.5" fill="{{ $pt['is_current'] ? '#7c3aed' : '#475569' }}" font-weight="700">{{ $pt['label'] }}</text>
                    <text x="{{ $pt['x'] }}" y="{{ $baseY + 31 }}" text-anchor="middle" font-size="9.5" fill="{{ $pt['is_current'] ? '#7c3aed' : '#059669' }}" font-weight="600">{{ $pt['is_current'] ? 'AKTIF' : 'LULUS' }}</text>
                @endforeach
            </svg>
        </div>
    </section>

    {{-- DIAGRAM 2: PETA RENCANA KURIKULUM & PRIORITAS (SEMESTER 1 – LULUS) --}}
    <section class="panel panel-body priority-panel" id="priority-roadmap-chart-{{ $chartUid }}" data-priority-chart aria-labelledby="priority-chart-title-{{ $chartUid }}">
        <div class="split priority-heading">
            <div>
                <h2 id="priority-chart-title-{{ $chartUid }}">Peta Rencana Kurikulum &amp; Prioritas (Semester 1 – {{ $maxSem }})</h2>
                <p class="muted">Panduan target SKS kurikulum &amp; Smart Study Planner dari awal hingga lulus. Klik titik atau tombol semester untuk memfilter daftar mata kuliah di bawah.</p>
            </div>
            @if(isset($showPlannerLink) && $showPlannerLink)
                <a class="btn secondary" href="{{ route('planner.index') }}">Buka Study Planner</a>
            @endif
        </div>

        <div data-chart-info-bar style="margin:.75rem 0;padding:.55rem .85rem;border-radius:8px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;font-size:.85rem;display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem;">
            <strong data-info-title>Menampilkan: Semua Semester (Smt 1 – {{ $maxSem }})</strong>
            <span data-info-detail>Total SKS Lulus: {{ $summary['sks'] ?? 0 }} / {{ $summary['target'] ?? 144 }} SKS · Klik semester untuk melihat rincian MK Wajib &amp; Pilihan</span>
        </div>

        <div style="width:100%;overflow-x:auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:.75rem;">
            <svg viewBox="0 0 {{ $svgW2 }} {{ $svgH }}" style="width:100%;min-width:560px;max-height:225px;display:block;overflow:visible;" role="img" aria-label="Peta rencana SKS dari semester 1 sampai semester {{ $maxSem }}">
                <defs>
                    <linearGradient id="grad-plan-{{ $chartUid }}" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#2563eb" stop-opacity="0.16" />
                        <stop offset="100%" stop-color="#2563eb" stop-opacity="0.01" />
                    </linearGradient>
                </defs>

                @foreach([0, 8, 16, 24] as $tick)
                    @php
                        $gy = round($padT + $plotH - (($tick / $maxY) * $plotH), 1);
                    @endphp
                    <line x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $svgW2 - $padR }}" y2="{{ $gy }}" stroke="{{ $tick === 0 ? '#cbd5e1' : '#f1f5f9' }}" stroke-width="1.2" />
                    <text x="{{ $padL - 8 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="11" fill="#94a3b8" font-weight="600">{{ $tick }}</text>
                @endforeach

                <polygon points="{{ $planArea }}" fill="url(#grad-plan-{{ $chartUid }})" />
                <polyline fill="none" stroke="#2563eb" stroke-width="2.8" stroke-dasharray="6 4" stroke-linecap="round" stroke-linejoin="round" points="{{ implode(' ', $planPts) }}" />

                @foreach($planTimeline as $pt)
                    <g class="chart-sem-node"
                       data-sem-node
                       data-semester="{{ $pt['semester'] }}"
                       data-label="{{ $pt['label'] }}{{ $pt['is_graduation'] ? ' (Target Lulus)' : '' }}"
                       data-planned="{{ $pt['planned_sks'] }}"
                       data-wajib="{{ $pt['wajib_sks'] }}"
                       data-lulus="{{ $pt['lulus_sks'] }}"
                       style="cursor:pointer;">
                        <rect x="{{ $pt['x'] - 30 }}" y="{{ $padT - 8 }}" width="60" height="{{ $plotH + 38 }}" fill="transparent" />
                        <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="6" fill="#2563eb" stroke="#ffffff" stroke-width="2" />
                        <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 10 }}" text-anchor="middle" font-size="11" fill="#1e3a8a" font-weight="700">{{ $pt['planned_sks'] }}</text>
                        <text x="{{ $pt['x'] }}" y="{{ $baseY + 18 }}" text-anchor="middle" font-size="11.5" fill="{{ $pt['is_graduation'] ? '#059669' : '#475569' }}" font-weight="{{ $pt['is_graduation'] ? '700' : '600' }}">{{ $pt['label'] }}</text>
                        @if($pt['is_graduation'])
                            <text x="{{ $pt['x'] }}" y="{{ $baseY + 31 }}" text-anchor="middle" font-size="9.5" fill="#059669" font-weight="700">LULUS</text>
                        @endif
                    </g>
                @endforeach
            </svg>
        </div>

        {{-- Navigasi Pill Per Semester + Filter Status --}}
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem;margin-top:1rem;">
            <div style="display:flex;flex-wrap:wrap;gap:.35rem;" role="group" aria-label="Pilih semester pada diagram">
                <button type="button" class="btn small" data-sem-btn="all">Semua Smt</button>
                @foreach($planTimeline as $pt)
                    <button type="button" class="btn secondary small" data-sem-btn="{{ $pt['semester'] }}">
                        {{ $pt['label'] }}
                    </button>
                @endforeach
            </div>

            <div class="priority-filter-wrap" style="margin:0;">
                <label for="priority-filter-{{ $chartUid }}">Status</label>
                <select id="priority-filter-{{ $chartUid }}" data-priority-filter>
                    <option value="all">Semua status</option>
                    <option value="ready">Siap diambil</option>
                    <option value="blocked">Terblokir syarat</option>
                    <option value="upcoming">Semester berikutnya</option>
                    <option value="passed">Sudah lulus</option>
                    <option value="elective">Pilihan belum dipilih</option>
                </select>
            </div>
        </div>

        {{-- Daftar Detail Mata Kuliah Prioritas --}}
        <div class="priority-course-list" style="margin-top:1rem;max-height:340px;overflow-y:auto;padding-right:.25rem;" data-priority-course-container>
            @if($sortedCourses->isEmpty())
                <p class="muted small-text">Belum ada data mata kuliah pada kurikulum aktif.</p>
            @else
                @foreach($sortedCourses as $course)
                    @php
                        $badgeStyle = match($course['status']) {
                            'passed' => 'background:#fef3c7;color:#92400e;border:1px solid #fde68a;',
                            'ready' => 'background:#d1fae5;color:#065f46;border:1px solid #a7f3d0;',
                            'blocked' => 'background:#fee2e2;color:#991b1b;border:1px solid #fecaca;',
                            'upcoming' => 'background:#e0e7ff;color:#1e40af;border:1px solid #c7d2fe;',
                            default => 'background:#f1f5f9;color:#334155;border:1px solid #e2e8f0;',
                        };
                    @endphp
                    <article class="priority-course" data-course-row data-course-sem="{{ $course['semester'] }}" data-course-status="{{ $course['status'] }}">
                        <div>
                            <strong>Smt {{ $course['semester'] }} · {{ $course['kode'] }} — {{ $course['nama'] }}</strong>
                            <small>
                                {{ $course['sks'] }} SKS ·
                                @if($course['required'])
                                    <span style="color:#059669;font-weight:700;">MK Wajib</span>
                                @else
                                    <span style="color:#475569;">MK Pilihan</span>
                                @endif
                            </small>
                            @if(!empty($course['missing_prerequisites']))
                                <small style="color:#b91c1c;">Prasyarat belum lulus: {{ collect($course['missing_prerequisites'])->map(fn($item)=>$item['kode'].' '.$item['nama'])->join(', ') }}</small>
                            @endif
                            @if(!empty($course['eligibility_reason']))
                                <small style="color:#b91c1c;">{{ $course['eligibility_reason'] }}</small>
                            @endif
                        </div>
                        <span class="badge" style="{{ $badgeStyle }}">{{ $course['status_label'] }}</span>
                    </article>
                @endforeach
            @endif
            <p class="muted small-text" data-empty-filter hidden>Tidak ada mata kuliah yang cocok dengan filter semester dan status yang dipilih.</p>
        </div>
    </section>
</div>