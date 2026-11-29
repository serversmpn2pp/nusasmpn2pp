<dl class="panel panel-pad nilai-impor-konteks" aria-label="Cakupan nilai">
    <div><dt>Mata pelajaran</dt><dd>{{ $penugasan->mataPelajaran->nama }}</dd></div>
    <div><dt>Kelas</dt><dd>{{ $penugasan->kelas->nama }}</dd></div>
    <div><dt>Tahun pelajaran</dt><dd>{{ $penugasan->tahunPelajaran->nama }}</dd></div>
    <div><dt>Semester</dt><dd>{{ ucfirst($semester) }}</dd></div>
</dl>
