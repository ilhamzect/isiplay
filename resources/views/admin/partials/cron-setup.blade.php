{{-- How to install the cron. Used on the dashboard notice and in Pengaturan ($regenerate = true adds "URL baru"). --}}
@php($cronUrl = \App\Support\WebCron::url())
<div class="cron-setup">
    <div class="cron-option">
        <strong>Cara mudah: URL cron</strong> <span class="badge badge-success">tanpa panel hosting</span>
        <p class="muted">Daftar gratis di layanan cron online (mis. cron-job.org), buat cron job baru, tempel URL ini, pilih jadwal <em>setiap menit</em>, lalu simpan.</p>
        <div class="copy-field">
            <input class="input" readonly value="{{ $cronUrl }}" onclick="this.select()" aria-label="URL cron">
            <button class="btn" type="button" data-copy="{{ $cronUrl }}">{{ lucide('copy') }} Salin</button>
        </div>
    </div>
    <div class="cron-option">
        <strong>Atau: cron job di panel hosting</strong> <span class="muted">(cPanel → Cron Jobs, setiap menit)</span>
        <div class="copy-field">
            <input class="input" readonly value="{{ \App\Support\WebCron::cronCommand() }}" onclick="this.select()" aria-label="Perintah cron">
            <button class="btn" type="button" data-copy="{{ \App\Support\WebCron::cronCommand() }}">{{ lucide('copy') }} Salin</button>
        </div>
    </div>
    @if ($regenerate ?? false)
        <form method="post" action="{{ route('admin.settings.cron-token') }}" onsubmit="return confirm('Buat URL cron baru? URL lama langsung berhenti bekerja, jadi perbarui juga di layanan cron Anda.')">
            @csrf
            <button class="btn btn-sm" type="submit">{{ lucide('refresh-cw') }} Buat URL baru</button>
            <span class="muted" style="font-size:13px">Pakai ini kalau URL cron sempat tersebar.</span>
        </form>
    @endif
</div>
