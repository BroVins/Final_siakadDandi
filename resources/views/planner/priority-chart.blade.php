<section class="panel panel-body priority-panel" data-priority-chart aria-labelledby="priority-chart-title">
    <div class="split priority-heading">
        <div>
            <h2 id="priority-chart-title">Prioritas mata kuliah</h2>
            <p class="muted">Status dihitung dari nilai yang sudah terbit, kurikulum aktif, prasyarat, dan kriteria akademik.</p>
        </div>
        @if(isset($showPlannerLink) && $showPlannerLink)
            <a class="btn secondary" href="{{ route('planner.index') }}">Buka Study Planner</a>
        @endif
    </div>

    <div class="priority-filter-wrap">
        <label for="priority-filter-{{ $priorityFilterId ?? 'default' }}">Tampilkan kategori</label>
        <select id="priority-filter-{{ $priorityFilterId ?? 'default' }}" data-priority-filter>
            <option value="all">Semua kategori</option>
            <option value="ready">Siap diambil</option>
            <option value="blocked">Terblokir syarat</option>
            <option value="upcoming">Semester berikutnya</option>
            <option value="passed">Sudah lulus</option>
            <option value="elective">Pilihan belum dipilih</option>
        </select>
    </div>

    <div class="priority-chart-list">
        @foreach($priorityMap['chart'] as $bar)
            <details class="priority-chart-row" data-priority-item data-priority-status="{{ $bar['key'] }}">
                <summary>
                    <span class="priority-chart-label">{{ $bar['label'] }}</span>
                    <span class="priority-track"><span class="priority-fill priority-{{ $bar['key'] }}" style="width:{{ $bar['width'] }}%"></span></span>
                    <strong>{{ $bar['count'] }}</strong>
                </summary>
                <div class="priority-course-list">
                    @php($categoryItems=collect($priorityMap['items'])->where('status',$bar['key']))
                    @forelse($categoryItems as $course)
                        <article class="priority-course">
                            <div>
                                <strong>{{ $course['kode'] }} · {{ $course['nama'] }}</strong>
                                <small>{{ $course['sks'] }} SKS · Semester anjuran {{ $course['semester'] }}{{ $course['required']?' · Wajib':'' }}</small>
                                @if($course['missing_prerequisites'])
                                    <small>Prasyarat belum lulus: {{ collect($course['missing_prerequisites'])->map(fn($item)=>$item['kode'].' '.$item['nama'])->join(', ') }}</small>
                                @endif
                                @if($course['eligibility_reason'])<small>{{ $course['eligibility_reason'] }}</small>@endif
                            </div>
                            <span class="badge">{{ $course['status_label'] }}</span>
                        </article>
                    @empty
                        <p class="muted small-text">Tidak ada mata kuliah pada kategori ini.</p>
                    @endforelse
                </div>
            </details>
        @endforeach
    </div>

    <div class="priority-steps">
        <h3>Urutan langkah yang disarankan</h3>
        <ol>
            <li><strong>Ambil mata kuliah berstatus siap.</strong> Dahulukan mata kuliah wajib yang sudah memenuhi prasyarat dan kriteria akademik.</li>
            <li><strong>Selesaikan prasyarat yang masih tertunda.</strong> Mata kuliah lanjutan baru dapat dipilih setelah nilai prasyarat berstatus lulus.</li>
            <li><strong>Ikuti semester anjuran.</strong> Mata kuliah semester berikutnya disiapkan setelah beban semester aktif selesai.</li>
            <li><strong>Periksa batas beban.</strong> Total pilihan KRS tidak boleh melebihi 24 SKS dalam satu semester.</li>
            <li><strong>Ajukan roadmap ke Dosen PA.</strong> Gunakan hasil rekomendasi sebagai dasar diskusi sebelum KRS diajukan.</li>
        </ol>
    </div>
</section>
