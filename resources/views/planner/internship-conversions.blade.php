<section class="panel panel-body planner-section" id="internship-conversion">
    <div class="split"><div><h2>Standar konversi magang</h2><p class="muted">Daftar ini dikendalikan Admin. Mahasiswa hanya dapat mengajukan mata kuliah yang memiliki aturan aktif dan harus memenuhi kriteria yang ditetapkan.</p></div></div>
    @forelse($internshipConversions as $rule)
        <details class="conversion-rule">
            <summary>
                <span><strong>{{ $rule->mataKuliah->kode }} · {{ $rule->mataKuliah->nama }}</strong><small>{{ $rule->sks_diakui }} SKS diakui</small></span>
                <span class="badge">Kriteria ditetapkan Admin</span>
            </summary>
            <div class="conversion-rule-body">
                <div><strong>Kompetensi / hasil belajar</strong><p>{{ $rule->kompetensi }}</p></div>
                <div><strong>Kriteria konversi</strong><p class="pre-line">{{ $rule->kriteria }}</p></div>
                <div><strong>Bukti yang wajib diserahkan</strong><p class="pre-line">{{ $rule->bukti }}</p></div>
            </div>
        </details>
    @empty
        <div class="inline-help">Admin belum menetapkan mata kuliah yang dapat dikonversi dari magang untuk kurikulum Anda.</div>
    @endforelse
</section>
