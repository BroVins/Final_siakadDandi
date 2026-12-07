@php
$metrics=$roadmap->metrics??[];
$snapshot=collect($roadmap->plan_snapshot??$roadmap->details->map(fn($d)=>[
    'mata_kuliah_id'=>$d->mata_kuliah_id,'semester_target'=>$d->semester_target,'kode'=>$d->mataKuliah->kode,'nama'=>$d->mataKuliah->nama,'sks'=>$d->mataKuliah->sks,'alasan'=>$d->alasan,'prioritas'=>$d->prioritas,
    'class_label'=>$d->kelas?->nama,'class_day'=>$d->kelas?->hari,'class_start'=>$d->kelas?->mulai,'class_end'=>$d->kelas?->selesai,'class_room'=>$d->kelas?->ruang,
])->all());
$start=$roadmap->semester_mulai??($snapshot->min('semester_target')??1);
@endphp
@if($metrics)<div class="result-summary {{ ($metrics['feasible']??false)?'result-ready':'result-attention' }}"><div><span class="eyebrow">HASIL SIMULASI</span><h3>{{ ($metrics['feasible']??false)?'Target simulasi tercapai':'Target perlu disesuaikan' }}</h3><p>{{ $metrics['earned_credits']??0 }} SKS sudah lulus + {{ $snapshot->sum('sks') }} SKS direncanakan = <strong>{{ $metrics['projected_credits']??0 }} SKS proyeksi</strong>.</p><small>Proyeksi mengasumsikan seluruh rencana lulus. Bukan jaminan kelulusan atau bukti KRS.</small></div><div class="result-numbers"><strong>{{ $metrics['credit_gap']??0 }}</strong><span>SKS masih kurang</span><strong>{{ count($metrics['unresolved']??[]) }}</strong><span>mata kuliah belum terjadwal</span></div></div>@endif
@if($roadmap->warnings)<details class="alert warning planner-warnings" open><summary><strong>Perlu ditinjau sebelum pengajuan</strong></summary><ul>@foreach($roadmap->warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul></details>@endif
@if(!empty($metrics['unresolved']))<details class="panel panel-body"><summary>Mengapa masih ada mata kuliah belum terjadwal?</summary><div class="table-wrap"><table><thead><tr><th>Mata kuliah</th><th>SKS</th><th>Alasan / tindakan</th></tr></thead><tbody>@foreach($metrics['unresolved'] as $item)<tr><td>{{ $item['kode'] }}</td><td>{{ $item['sks'] }}</td><td>{{ $item['reason'] }}</td></tr>@endforeach</tbody></table></div></details>@endif
<p class="section-intro no-print">Buka kartu semester untuk melihat rincian mata kuliah dan alasannya. Kelas semester aktif ditampilkan lebih dahulu.</p>
<div class="roadmap-timeline">
@foreach(range($start,$roadmap->target_lulus) as $semester)
    @php($items=$snapshot->where('semester_target',$semester))
    @php($sem=$metrics['semesters'][$semester]??null)
    <details class="panel semester-panel" @if($semester===$start) open @endif>
        <summary class="semester-summary"><span class="semester-title"><span class="semester-dot">{{ $semester }}</span><span><strong>Semester {{ $semester }}</strong><small>{{ $semester===$start?'Semester aktif · kelas nyata':'Proyeksi · penawaran belum pasti' }}{{ $sem?' · '.ucfirst($sem['period']):'' }}</small></span></span><span class="semester-load"><strong>{{ $items->sum('sks') }}{{ $sem?' / '.$sem['limit']:'' }} SKS</strong><small>{{ $items->count() }} mata kuliah</small></span></summary>
        @if($items->isNotEmpty())<div class="table-wrap"><table><caption class="sr-only">Rencana semester {{ $semester }}</caption><thead><tr><th>Kode</th><th>Mata kuliah</th><th>SKS</th><th>Prioritas & alasan</th><th>Kelas rekomendasi</th></tr></thead><tbody>
        @foreach($items as $d)<tr><td>{{ $d['kode'] }}@if(!empty($d['source_page']))<small class="block muted">PDF hlm. {{ $d['source_page'] }}</small>@endif</td><td><strong>{{ $d['nama'] }}</strong>@if(isset($d['sifat']))<small class="block muted">{{ $d['sifat'] }}</small>@endif</td><td>{{ $d['sks'] }}</td><td><span class="badge">{{ $d['prioritas']===1?'Utama':'Pilihan' }}</span><small class="block muted">{{ $d['alasan'] }}</small></td><td>@if($d['class_label']??null)<strong>{{ $d['class_label'] }}</strong><small class="block muted">{{ $d['class_day'] }} {{ substr($d['class_start'],0,5) }}–{{ substr($d['class_end'],0,5) }} · {{ $d['class_room'] }}</small>@else<span class="muted">Belum ada kelas / jadwal pasti</span>@endif</td></tr>@endforeach
        </tbody></table></div>@else<div class="semester-empty"><strong>Belum ada mata kuliah pada semester ini.</strong><p>{{ $semester===$start?'Periksa kelas yang dibuka, mata kuliah lulus, dan prasyarat yang tercatat bersama admin atau PA.':'Tidak ada mata kuliah yang dapat ditempatkan dengan batas SKS, semester anjuran, dan asumsi penawaran yang dipilih.' }}</p></div>@endif
    </details>
@endforeach
</div>
@if(!empty($metrics['assumptions']))<details class="panel panel-body assumptions"><summary>Asumsi dan batas simulasi</summary><ul>@foreach($metrics['assumptions'] as $assumption)<li>{{ $assumption }}</li>@endforeach</ul></details>@endif
@if($roadmap->approvals->isNotEmpty())<section class="panel"><header class="panel-heading"><h2>Riwayat review Dosen PA</h2></header><div class="panel-body">@foreach($roadmap->approvals as $a)<article class="announcement"><div class="split"><strong>{{ $a->dosen->nama }}</strong>@include('layouts.status',['status'=>$a->status])</div><p>{{ $a->catatan??'Disetujui tanpa catatan.' }}</p><small class="muted">{{ $a->created_at->format('d/m/Y H:i') }}</small></article>@endforeach</div></section>@endif
