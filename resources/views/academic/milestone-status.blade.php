<section class="panel panel-body milestone-panel" aria-labelledby="milestone-title">
    <div class="split">
        <div><h2 id="milestone-title">Kelayakan tahapan akademik</h2><p class="muted">Syarat yang digunakan Smart Study Planner dan proses Tugas Akhir.</p></div>
    </div>
    <div class="milestone-grid">
        <article class="milestone-card {{ $milestones['sempro']['eligible']?'is-ready':'is-pending' }}">
            <div class="split"><h3>Seminar Proposal</h3><span class="badge {{ $milestones['sempro']['eligible']?'badge-success':'badge-warning' }}">{{ $milestones['sempro']['eligible']?'Memenuhi':'Belum memenuhi' }}</span></div>
            <strong>Semester {{ $milestones['sempro']['minimum_semester'] }} · {{ $milestones['sempro']['minimum_credits'] }} SKS</strong>
            <p>Semester saat ini: {{ $milestones['sempro']['semester'] }}. SKS lulus: {{ $milestones['sempro']['credits'] }}.</p>
            @unless($milestones['sempro']['eligible'])<small>{{ $milestones['sempro']['reason'] }}</small>@endunless
        </article>
        <article class="milestone-card {{ $milestones['ta']['eligible']?'is-ready':'is-pending' }}">
            <div class="split"><h3>Tugas Akhir / Skripsi</h3><span class="badge {{ $milestones['ta']['eligible']?'badge-success':'badge-warning' }}">{{ $milestones['ta']['eligible']?'Memenuhi':'Belum memenuhi' }}</span></div>
            <strong>{{ $milestones['ta']['projected_credits'] }} / {{ $milestones['ta']['target_credits'] }} SKS</strong>
            <p>{{ $milestones['ta']['credits'] }} SKS lulus + {{ $milestones['ta']['course_credits'] }} SKS mata kuliah Tugas Akhir.</p>
            @unless($milestones['ta']['eligible'])<small>{{ $milestones['ta']['reason'] }}</small>@endunless
        </article>
    </div>
</section>
