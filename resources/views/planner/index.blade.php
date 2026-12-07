@extends('layouts.app')
@section('title','Smart Study Planner')
@section('content')
@php
    $locked=$m->status!=='aktif' || $roadmap?->status==='submitted' || $catalog->isEmpty();
    $step=!$roadmap?2:($roadmap->status==='approved' && $fresh?5:($roadmap->status==='submitted'?4:3));
@endphp
<section class="planner-hero">
    <div><span class="eyebrow">PUSAT PERENCANAAN STUDI</span><h1>Smart Study Planner</h1><p>Dari kurikulum, menjadi rencana. Dari rencana, menjadi langkah berikutnya.</p>
        <div class="hero-tags"><span>{{ $m->kurikulum_tahun?'Kurikulum '.$m->kurikulum_tahun:'Kurikulum lama' }}</span><span>{{ $m->prodi->nama_prodi }}</span><span>Semester {{ $m->semester }}</span></div>
    </div>
    <div class="hero-context"><small>SEMESTER AKADEMIK AKTIF</small><strong>{{ $term->nama }}</strong><span>{{ $term->isOpen()?'Pengisian KRS sedang dibuka':'Pengisian KRS sedang ditutup' }}</span></div>
</section>
<nav class="planner-flow no-print" aria-label="Alur Smart Study Planner">
    @foreach([[1,'Data akademik','academic-data'],[2,'Preferensi','planner-preferences'],[3,'Roadmap','roadmap-results'],[4,'Review PA','review-stage'],[5,'KRS','krs-stage']] as [$number,$label,$anchor])
    <a href="#{{ $anchor }}" class="{{ $step===$number?'is-current':'' }} {{ $step>$number?'is-done':'' }}" @if($step===$number) aria-current="step" @endif><span>{{ $number }}</span><strong>{{ $label }}</strong></a>
    @endforeach
</nav>
@if(!$fresh)<div class="alert warning" role="status"><div><strong>Data rencana berubah.</strong><p>Roadmap ini perlu dihitung ulang. Tarik pengajuan yang masih menunggu, lalu buat roadmap baru. Riwayat lama tetap tersimpan.</p></div></div>@endif
@if($summary['unmapped_count'])<div class="alert warning"><div><strong>Ekivalensi perlu diverifikasi.</strong><p>{{ $summary['unmapped_count'] }} mata kuliah lulus berada di luar kurikulum aktif. Nilainya tetap tersimpan, tetapi tidak otomatis dihitung sebagai SKS kurikulum {{ $m->kurikulum_tahun?:'lama' }}. Hubungi program studi untuk pemeriksaan padanan.</p></div></div>@endif
<div class="stats-grid planner-metrics">
    <div class="metric"><small>SKS lulus terverifikasi</small><strong>{{ $summary['sks'] }}<em>/ {{ $summary['target'] }}</em></strong><p>Nilai terbit dalam kurikulum aktif</p></div>
    <div class="metric"><small>SKS menuju target</small><strong>{{ $summary['remaining'] }}</strong><p>Target dari pengaturan program studi</p></div>
    <div class="metric"><small>Wajib belum lulus</small><strong>{{ $summary['required_remaining'] }}</strong><p>Alternatif Agama dihitung satu kebutuhan</p></div>
    <div class="metric"><small>Batas SKS per semester</small><strong>{{ $limit }}<em>SKS</em></strong><p>Maksimum tetap 24 SKS setiap semester</p></div>
</div>
@include('academic.milestone-status')
@include('planner.priority-chart',['priorityMap'=>$priorityMap,'priorityFilterId'=>'planner','showPlannerLink'=>false])
<section class="panel planner-section" id="academic-data">
    <header class="panel-heading"><h2><span class="step-number">1</span> Data akademik</h2><a href="#curriculum-catalog" data-open-catalog>Lihat kurikulum</a></header>
    <div class="panel-body"><p class="section-intro">Periksa fondasi rencana Anda. Data yang belum siap disertai tindakan yang perlu dilakukan.</p>
        <div class="readiness-grid">
            <div class="readiness-item"><span class="readiness-dot {{ $m->status==='aktif'?'ok':'attention' }}"></span><div><strong>Mahasiswa {{ $m->status }}</strong><p>{{ $m->status==='aktif'?'Profil dapat digunakan untuk membuat rencana.':'Hubungi admin untuk pembaruan status akademik.' }}</p></div></div>
            <div class="readiness-item"><span class="readiness-dot {{ $catalog->isNotEmpty()?'ok':'attention' }}"></span><div><strong>{{ $catalog->count() }} entri kurikulum</strong><p>{{ $catalog->isNotEmpty()?'Termasuk mata kuliah wajib, pilihan, dan alternatif.':'Minta admin melengkapi kurikulum sesuai tahun pada profil.' }}</p></div></div>
            <div class="readiness-item"><span class="readiness-dot {{ $m->dosen_pa_id?'ok':'attention' }}"></span><div><strong>{{ $m->dosenPA?->nama??'Dosen PA belum ditetapkan' }}</strong><p>{{ $m->dosen_pa_id?'Pengajuan akan dikirim ke pembimbing ini.':'Rencana dapat disimulasikan, tetapi belum dapat diajukan.' }}</p></div></div>
            <div class="readiness-item"><span class="readiness-dot {{ $offeredCount?'ok':'attention' }}"></span><div><strong>{{ $offeredCount }} mata kuliah dengan kelas tersedia</strong><p>{{ $offeredCount?'Kapasitas, prasyarat, dan jadwal diperiksa lagi saat pengajuan.':'Minta admin membuka kelas. Rencana semester mendatang tetap dapat disimulasikan.' }}</p></div></div>
        </div>
        @if($source)<div class="source-note"><strong>Dasar: {{ $source['source_filename'] }}</strong><p>Kode, nama, SKS, sifat, dan semester mengikuti PDF. Angka 0 SKS diakui pada PDF tidak diimpor sebagai transkrip Anda. Prasyarat, aturan pilihan, dan ekivalensi tidak dijelaskan dalam sumber.</p></div>@else<div class="source-note"><strong>Profil Anda masih menggunakan kurikulum lama.</strong><p>Untuk memakai sumber 2026, admin perlu mengimpor katalog lalu menetapkan tahun kurikulum 2026 pada profil. Riwayat akademik tidak dipindahkan otomatis.</p></div>@endif
    </div>
</section>
<section class="panel planner-section" id="planner-preferences">
    <header class="panel-heading"><h2><span class="step-number">2</span> Preferensi rencana</h2><span class="muted small-text">Belum mengubah KRS</span></header>
    <form action="{{ route('planner.generate') }}" method="post" data-planner-form>
        @csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string)\Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="preferences_submitted" value="1">
        <fieldset class="planner-fields" @disabled($locked)><legend class="sr-only">Atur target dan preferensi Smart Study Planner</legend>
            <div class="planner-form-grid">
                <label for="target_lulus">Target lulus pada semester<input id="target_lulus" name="target_lulus" type="number" required min="{{ $m->semester }}" max="{{ $m->prodi->batas_semester }}" value="{{ old('target_lulus',$roadmap?->target_lulus??min($m->prodi->batas_semester,max(8,$m->semester))) }}" aria-describedby="target-help"><small id="target-help">Nomor semester studi, bukan tahun. Rentang {{ $m->semester }} sampai {{ $m->prodi->batas_semester }}.</small></label>
                @if($religion->isNotEmpty())<label for="religion_course_id">Mata kuliah Pendidikan Agama<select id="religion_course_id" name="religion_course_id" required aria-describedby="religion-help"><option value="">Pilih satu mata kuliah</option>@foreach($religion as $r)<option value="{{ $r->mata_kuliah_id }}" @selected((string)old('religion_course_id',$preferences['religion_course_id']??'')===(string)$r->mata_kuliah_id)>{{ $r->mataKuliah->kode }} · {{ $r->mataKuliah->nama }}{{ in_array($r->mata_kuliah_id,$passed,true)?' (sudah lulus)':'' }}</option>@endforeach</select><small id="religion-help">Satu alternatif untuk simulasi, bukan enam kewajiban. Konfirmasi aturan kelompok dengan prodi.</small></label>@endif
            </div>
            <input type="hidden" name="respect_recommended" value="0"><label class="check-label recommended-check"><input type="checkbox" name="respect_recommended" value="1" @checked(old('respect_recommended',$preferences['respect_recommended']))> Jangan tempatkan mata kuliah sebelum semester anjuran</label>
            <p class="muted small-text">Menonaktifkan opsi ini hanya mengizinkan percepatan dalam simulasi, bukan mengubah ketentuan resmi kampus.</p>
            @if($catalog->where('status_wajib',false)->isNotEmpty())
            <details class="elective-picker" @if($errors->any() && old('elective_ids')) open @endif><summary>Pilih mata kuliah pilihan <span class="badge" data-elective-count>Opsional</span></summary>
                <p class="muted small-text">{{ $m->kurikulum_tahun===2026?'Hanya pilihan yang dicentang akan dimasukkan, kecuali jika menjadi prasyarat yang diatur admin. Tidak ada jalur peminatan yang ditebak dari kode.':'Pada kurikulum lama, planner dapat menambahkan pilihan untuk menutup kekurangan SKS. Centang untuk memprioritaskan pilihan tertentu.' }}</p>
                <div class="elective-grid">@foreach($catalog->where('status_wajib',false) as $e)
                @php($done=in_array($e->mata_kuliah_id,$passed,true))
                <label class="elective-option"><input type="checkbox" name="elective_ids[]" value="{{ $e->mata_kuliah_id }}" data-elective-sks="{{ $e->mataKuliah->sks }}" @checked(in_array($e->mata_kuliah_id,(array)old('elective_ids',$preferences['elective_ids']??[]))) @disabled($done)><span><strong>{{ $e->mataKuliah->nama }}</strong><small>{{ $e->mataKuliah->kode }} · {{ $e->mataKuliah->sks }} SKS · Smt {{ $e->semester }}{{ $done?' · Sudah lulus':'' }}</small></span></label>
                @endforeach</div>
            </details>@endif
            <div class="planner-submit"><button class="btn" type="submit">Buat roadmap @include('layouts.icon',['name'=>'arrow'])</button><p class="muted small-text">Rencana baru tersimpan sebagai draft. Tidak memesan kuota dan tidak menghapus riwayat sebelumnya.</p></div>
        </fieldset>
        @if($locked)<div class="inline-help">{{ $roadmap?->status==='submitted'?'Pengajuan masih menunggu PA. Tarik pengajuan pada langkah 4 sebelum mengubah preferensi.':($m->status!=='aktif'?'Pembuatan rencana menunggu status mahasiswa aktif.':'Kurikulum belum tersedia. Hubungi admin akademik.') }}</div>@endif
    </form>
</section>
<section id="roadmap-results" class="planner-section">
    <div class="page-heading compact"><div><h2><span class="step-number">3</span> Tinjau roadmap</h2><p>{{ $roadmap?'Roadmap #'.$roadmap->id.' · Target semester '.$roadmap->target_lulus.' · '.$roadmap->created_at->format('d/m/Y H:i'):'Hasil simulasi akan muncul setelah Anda membuat rencana.' }}</p></div>@if($roadmap)<div class="actions no-print"><a class="btn secondary small" href="{{ route('planner.export',$roadmap) }}">Ekspor CSV</a><a class="btn secondary small" href="{{ route('planner.show',$roadmap) }}">Detail / cetak</a>@include('layouts.status',['status'=>$roadmap->status])</div>@endif</div>
    @if($roadmap)@include('planner.roadmap')@else<div class="panel planner-empty"><span class="empty-symbol" aria-hidden="true">↗</span><h2>Rencana dimulai dari target Anda</h2><p>Lengkapi preferensi pada langkah 2. Planner akan memeriksa batas SKS, mata kuliah lulus, prasyarat yang tercatat, serta jadwal dan kuota kelas aktif.</p><a href="#planner-preferences" class="btn secondary">Atur preferensi</a></div>@endif
</section>
<div class="next-stage-grid">
    <section class="panel panel-body planner-section" id="review-stage"><h2><span class="step-number">4</span> Review Dosen PA</h2>
        @if(!$roadmap)<p>Buat dan tinjau roadmap terlebih dahulu.</p>
        @elseif($roadmap->status==='submitted')<p><strong>Menunggu review {{ $m->dosenPA?->nama }}.</strong> Rencana terkunci sampai direview atau ditarik.</p><form method="post" action="{{ route('planner.withdraw',$roadmap) }}">@csrf<button class="btn secondary stage-button">Tarik pengajuan</button></form>
        @elseif($roadmap->status==='approved')<p><strong>Roadmap disetujui.</strong> Persetujuan rencana belum sama dengan KRS final. Lanjutkan langkah 5.</p>
        @else<p>{{ $roadmap->status==='rejected'?'Periksa catatan PA di bawah roadmap. Sesuaikan preferensi, buat rencana baru bila perlu, lalu ajukan kembali.':'Sudah memeriksa beban, kelas rekomendasi, dan peringatan? Kirim roadmap untuk mendapat masukan PA.' }}</p>
        <form method="post" action="{{ route('planner.submit',$roadmap) }}">@csrf<button class="btn stage-button" @disabled(!$fresh || !$m->dosen_pa_id || $m->status!=='aktif' || $roadmap->details->isEmpty())>Ajukan ke Dosen PA</button></form>
        @if(!$fresh || !$m->dosen_pa_id || $roadmap->details->isEmpty())<p class="small-text muted">Pengajuan memerlukan data terbaru, Dosen PA, dan rencana berisi mata kuliah.</p>@endif
        @endif
    </section>
    <section class="panel panel-body planner-section" id="krs-stage"><h2><span class="step-number">5</span> Lanjutkan ke KRS</h2>
        @if($roadmap?->status==='approved' && $fresh)
            @if($krs)<p>KRS semester ini berstatus <strong>{{ ['draft'=>'draft','rejected'=>'perlu revisi','submitted'=>'menunggu review','approved'=>'final'][$krs->status]??$krs->status }}</strong>. Kelola pilihan melalui halaman KRS.</p><a class="btn stage-button" href="{{ route('krs.index') }}">Buka KRS</a>
            @else<p>Salin kelas rekomendasi semester aktif menjadi draft KRS, periksa, lalu ajukan. Draft belum memesan tempat.</p><form method="post" action="{{ route('planner.krs-draft',$roadmap) }}">@csrf<button class="btn stage-button" @disabled(!$term->isOpen() || !$roadmap->details->where('semester_target',$m->semester)->count())>Buat draft KRS dari roadmap</button></form>@if(!$term->isOpen())<p class="small-text muted">Tersedia setelah periode pengisian KRS dibuka.</p>@endif
            @endif
        @else<p>Tersedia setelah roadmap terbaru disetujui PA. Setelah KRS diajukan dan disetujui, jadwal kuliah mengikuti KRS final.</p><span class="badge">Menunggu persetujuan roadmap</span>@endif
    </section>
</div>
@include('planner.internship-conversions')
@include('planner.catalog')
@if($history->count())<details class="panel panel-body no-print" id="planner-history" @if(request()->has('history_page')) open @endif><summary>Riwayat roadmap <span class="muted">({{ $history->total() }})</span></summary><p class="muted small-text">Riwayat mempertahankan hasil pada saat rencana dibuat. Roadmap terbaru menjadi acuan pengajuan KRS.</p><div class="list">@foreach($history as $old)<a href="{{ route('planner.show',$old) }}"><span>Roadmap #{{ $old->id }} · Target semester {{ $old->target_lulus }} · {{ $old->created_at->format('d/m/Y H:i') }}</span>@include('layouts.status',['status'=>$old->status])</a>@endforeach</div>{{ $history->fragment('planner-history')->links() }}</details>@endif
@endsection
