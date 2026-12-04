<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
$user = require_role_page('admin');
$csrf = csrf_token();
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="robots" content="noindex">
  <title>Dashboard Admin — Smart Campus Canteen</title>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: {
      colors: { brand: { 50:'#FFF3EA', 100:'#FFE2CC', 500:'#E8590C', 600:'#C94A07', 700:'#9E3A06' }, char: '#1F1B18', paper: '#FAF7F2' },
      fontFamily: { display: ['"Bricolage Grotesque"','sans-serif'], sans: ['"DM Sans"','system-ui','sans-serif'] } } } }
  </script>
  <script src="../assets/qrcode.js"></script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
  <style>
    [x-cloak]{display:none!important}
    .no-scrollbar::-webkit-scrollbar{display:none}.no-scrollbar{scrollbar-width:none}
    :focus-visible{outline:3px solid #E8590C;outline-offset:2px}
    .inp{width:100%;border-radius:.75rem;border:1px solid #d6d3d1;padding:.6rem .85rem;font-size:.875rem;background:#fff}
    .inp:focus{border-color:#E8590C}
    @media (prefers-reduced-motion: reduce){*{transition:none!important}}
  </style>
</head>
<body class="bg-paper font-sans text-char antialiased" x-data="admin()" x-init="init()" x-cloak>

<header class="sticky top-0 z-30 border-b border-stone-200 bg-char text-white">
  <div class="mx-auto flex h-14 max-w-7xl items-center justify-between px-4">
    <div class="flex items-center gap-2.5">
      <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-500 text-lg">🍴</span>
      <div class="leading-tight"><p class="font-display text-base font-extrabold">Smart Campus Canteen</p><p class="text-[11px] text-white/60">Panel Super Admin · <?= e($user['full_name']) ?></p></div>
    </div>
    <div class="flex items-center gap-2">
      <a href="../index.php" class="hidden rounded-full border border-white/30 px-3 py-1.5 text-xs font-bold sm:block">Lihat toko</a>
      <form method="post" action="../auth/logout.php"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button class="rounded-full bg-white px-3.5 py-1.5 text-xs font-bold text-char">Keluar</button></form>
    </div>
  </div>
  <nav class="no-scrollbar mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4" aria-label="Menu admin">
    <template x-for="t in tabs" :key="t.id">
      <button type="button" @click="go(t.id)" class="relative shrink-0 border-b-[3px] px-4 py-2.5 text-sm font-bold transition"
        :class="tab === t.id ? 'border-brand-500 text-white' : 'border-transparent text-white/55 hover:text-white'">
        <span x-text="t.label"></span>
        <span x-show="t.id === 'tenants' && ov.tenants_pending > 0" class="ml-1 rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px]" x-text="ov.tenants_pending"></span>
      </button>
    </template>
  </nav>
</header>

<main class="mx-auto max-w-7xl px-4 py-6">
  <p x-show="error" class="mb-4 rounded-2xl bg-red-50 p-3 text-sm font-semibold text-red-700" role="alert" x-text="error"></p>

  <!-- ============ RINGKASAN ============ -->
  <section x-show="tab === 'overview'">
    <h1 class="font-display text-3xl font-extrabold">Ringkasan hari ini</h1>
    <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div class="rounded-3xl bg-char p-5 text-white"><p class="text-xs text-white/60">Transaksi hari ini</p><p class="font-display text-4xl font-extrabold" x-text="ov.today.orders"></p></div>
      <div class="rounded-3xl bg-brand-500 p-5 text-white"><p class="text-xs text-white/70">Porsi terjual</p><p class="font-display text-4xl font-extrabold" x-text="ov.today.porsi"></p></div>
      <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200"><p class="text-xs text-stone-500">Pesanan berjalan</p><p class="font-display text-4xl font-extrabold" x-text="ov.open"></p></div>
      <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200"><p class="text-xs text-stone-500">🪑 Makan di tempat</p><p class="font-display text-4xl font-extrabold" x-text="ov.today.dine_in"></p></div>
    </div>
    <div class="mt-4 grid gap-4 lg:grid-cols-3">
      <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
        <h2 class="font-bold">Tenant</h2>
        <p class="mt-2 text-sm"><b x-text="ov.tenants_active"></b> aktif · <b class="text-brand-600" x-text="ov.tenants_pending"></b> menunggu persetujuan</p>
        <button type="button" x-show="ov.tenants_pending > 0" @click="go('tenants')" class="mt-3 rounded-full bg-brand-500 px-4 py-2 text-sm font-bold text-white">Tinjau pendaftar</button>
      </div>
      <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
        <h2 class="font-bold">🏆 Terlaris hari ini</h2>
        <p x-show="!ov.top.length" class="mt-2 text-sm text-stone-500">Belum ada penjualan.</p>
        <ol class="mt-2 space-y-1 text-sm"><template x-for="(p, i) in ov.top" :key="p.name"><li class="flex justify-between"><span x-text="(i + 1) + '. ' + p.name"></span><b x-text="p.qty + ' porsi'"></b></li></template></ol>
      </div>
      <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
        <h2 class="font-bold">⚠ Stok menipis / habis</h2>
        <p x-show="!ov.low_stock.length" class="mt-2 text-sm text-stone-500">Semua stok aman.</p>
        <ul class="mt-2 space-y-1 text-sm"><template x-for="m in ov.low_stock" :key="m.id"><li class="flex justify-between gap-2"><span class="truncate" x-text="m.name + ' · ' + m.tenant"></span><b :class="m.stock == 0 ? 'text-red-600' : 'text-amber-600'" x-text="m.stock == 0 ? 'Habis' : m.stock"></b></li></template></ul>
      </div>
    </div>
  </section>

  <!-- ============ MENU ============ -->
  <section x-show="tab === 'menus'">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-3xl font-extrabold">Menu & Stok Global</h1>
      <div class="flex gap-2">
        <select x-model.number="menuTenantFilter" class="inp !w-auto" aria-label="Filter tenant">
          <option value="0">Semua tenant</option>
          <template x-for="t in tenantOptions" :key="t.id"><option :value="t.id" x-text="t.name"></option></template>
        </select>
        <button type="button" @click="openMenuForm()" class="rounded-full bg-brand-500 px-5 py-2.5 text-sm font-bold text-white">+ Menu baru</button>
      </div>
    </div>
    <div class="mt-4 overflow-x-auto rounded-3xl bg-white ring-1 ring-stone-200">
      <table class="w-full min-w-[760px] text-sm">
        <thead class="bg-stone-50 text-left text-xs text-stone-500"><tr><th class="p-3">Menu</th><th class="p-3">Tenant</th><th class="p-3">Harga</th><th class="p-3">Label</th><th class="p-3">Stok</th><th class="p-3 text-right">Aksi</th></tr></thead>
        <tbody>
          <template x-for="m in shownMenus" :key="m.id">
            <tr class="border-t border-stone-100">
              <td class="p-3"><div class="flex items-center gap-3">
                <div class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-xl bg-brand-100">
                  <img x-show="m.image_url" :src="m.image_url" alt="" class="h-full w-full object-cover" @error="$el.style.display='none'"><span x-show="!m.image_url">🍽️</span></div>
                <div><p class="font-bold" x-text="m.name"></p><p class="text-xs text-stone-500" x-text="m.category"></p></div></div></td>
              <td class="p-3" x-text="m.tenant_name"></td>
              <td class="p-3"><span x-text="rp(m.price)" :class="m.promo_price && m.is_promo ? 'text-stone-400 line-through' : 'font-bold'"></span><b x-show="m.promo_price && m.is_promo" class="block text-brand-600" x-text="rp(m.promo_price)"></b></td>
              <td class="p-3"><span x-show="m.is_hit" class="mr-1 rounded-full bg-char px-2 py-0.5 text-[11px] font-bold text-white">HITS</span><span x-show="m.is_promo" class="rounded-full bg-brand-500 px-2 py-0.5 text-[11px] font-bold text-white">PROMO</span></td>
              <td class="p-3"><div class="flex items-center gap-1.5">
                <input type="number" min="0" max="9999" x-model.number="m.edit" @keydown.enter="saveStock(m)" class="inp !w-20 !px-2 !py-1.5 text-center" :aria-label="'Stok ' + m.name">
                <button type="button" @click="saveStock(m)" class="rounded-full bg-stone-200 px-3 py-1.5 text-xs font-bold" x-show="m.edit !== m.stock">Simpan</button></div></td>
              <td class="p-3 text-right"><button type="button" @click="openMenuForm(m)" class="rounded-full border border-stone-300 px-3 py-1.5 text-xs font-bold">Edit</button>
                <button type="button" @click="deleteMenu(m)" class="ml-1 rounded-full border border-red-300 px-3 py-1.5 text-xs font-bold text-red-700">Hapus</button></td>
            </tr>
          </template>
          <tr x-show="!shownMenus.length"><td colspan="6" class="p-8 text-center text-stone-500">Belum ada menu.</td></tr>
        </tbody>
      </table>
    </div>
  </section>

  <!-- ============ TENANT ============ -->
  <section x-show="tab === 'tenants'">
    <h1 class="font-display text-3xl font-extrabold">Master Data Tenant</h1>
    <div class="mt-4 space-y-3">
      <template x-for="t in tenants" :key="t.user_id">
        <article class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="font-display text-xl font-extrabold" x-text="t.stall_name"></h2>
              <p class="text-sm font-semibold" x-text="t.full_name"></p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-bold" :class="{ 'bg-emerald-100 text-emerald-800': t.status === 'active', 'bg-amber-100 text-amber-800': t.status === 'pending', 'bg-red-100 text-red-700': t.status === 'suspended' }"
              x-text="({ active: 'Aktif', pending: 'Menunggu persetujuan', suspended: 'Dinonaktifkan' })[t.status]"></span>
          </div>
          <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-xs text-stone-500">Email</dt><dd x-text="t.email"></dd></div>
            <div><dt class="text-xs text-stone-500">WhatsApp</dt><dd x-text="t.phone"></dd></div>
            <div><dt class="text-xs text-stone-500">Bergabung</dt><dd x-text="t.created_at.slice(0, 10)"></dd></div>
            <div class="sm:col-span-2"><dt class="text-xs text-stone-500">NIK / Alamat KTP</dt><dd x-text="t.address_ktp || '-'"></dd></div>
            <div><dt class="text-xs text-stone-500">Komisi kantin · Jumlah menu</dt><dd x-text="t.commission_percent + '% · ' + t.menu_count + ' menu'"></dd></div>
          </dl>
          <div class="mt-3 flex flex-wrap gap-2">
            <button type="button" x-show="t.status !== 'active'" @click="setTenantStatus(t, 'active')" class="rounded-full bg-emerald-600 px-4 py-2 text-xs font-bold text-white" x-text="t.status === 'pending' ? 'Setujui & aktifkan' : 'Aktifkan kembali'"></button>
            <button type="button" x-show="t.status === 'active'" @click="setTenantStatus(t, 'suspended')" class="rounded-full border border-amber-400 px-4 py-2 text-xs font-bold text-amber-800">Nonaktifkan (suspend)</button>
            <button type="button" x-show="t.status === 'pending'" @click="setTenantStatus(t, 'suspended')" class="rounded-full border border-stone-300 px-4 py-2 text-xs font-bold">Tolak</button>
            <button type="button" @click="openTenantForm(t)" class="rounded-full border border-stone-300 px-4 py-2 text-xs font-bold">Edit data</button>
            <button type="button" @click="deleteTenant(t)" class="rounded-full border border-red-300 px-4 py-2 text-xs font-bold text-red-700">Hapus</button>
          </div>
        </article>
      </template>
      <p x-show="!tenants.length" class="rounded-3xl border border-dashed border-stone-300 p-10 text-center text-stone-500">Belum ada tenant terdaftar.</p>
    </div>
  </section>

  <!-- ============ LAPORAN OPERASIONAL (harian / mingguan / bulanan) ============ -->
  <section x-show="tab === 'report'">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="font-display text-3xl font-extrabold">Laporan Operasional</h1><p class="text-sm text-stone-500" x-text="rep ? rep.range.label : ''"></p></div>
      <div class="flex flex-wrap items-end gap-2">
        <div class="grid grid-cols-3 rounded-full bg-stone-200 p-1 text-xs font-bold" role="tablist" aria-label="Periode laporan">
          <template x-for="p in periods" :key="p.id">
            <button type="button" role="tab" :aria-selected="period === p.id" @click="setPeriod(p.id)" class="rounded-full px-3.5 py-1.5 transition" :class="period === p.id ? 'bg-white shadow' : 'text-stone-500'" x-text="p.label"></button>
          </template>
        </div>
        <label x-show="period !== 'monthly'" class="text-xs font-bold"><span x-text="period === 'weekly' ? 'Tanggal dalam minggu' : 'Tanggal'"></span> <input type="date" x-model="refDate" @change="loadReport()" class="inp mt-1"></label>
        <label x-show="period === 'monthly'" class="text-xs font-bold">Bulan <input type="month" x-model="refMonth" @change="loadReport()" class="inp mt-1"></label>
        <label class="text-xs font-bold">Tenant
          <select x-model="repTenant" @change="loadReport()" class="inp mt-1"><option value="0">Semua tenant</option><template x-for="t in repTenants" :key="t.id"><option :value="t.id" x-text="t.name"></option></template></select></label>
        <a :href="reportQuery('print_report.php')" target="_blank" rel="noopener" class="rounded-full bg-char px-4 py-2.5 text-sm font-bold text-white">🖨 Cetak Laporan (Print Out)</a>
        <a :href="reportQuery('export_csv.php')" class="rounded-full border border-stone-300 bg-white px-4 py-2.5 text-sm font-bold">⬇ Export CSV</a>
      </div>
    </div>
    <p class="mt-3 rounded-2xl bg-stone-100 p-3 text-xs text-stone-600">Laporan ini menampilkan <b>operasional</b> tenant (jumlah transaksi, porsi, menu terlaris, metode bayar, tempat makan). Nilai pendapatan tenant tidak ditampilkan kepada Admin.</p>

    <template x-if="rep">
      <div class="mt-4 space-y-4">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
          <div class="rounded-3xl bg-char p-4 text-white"><p class="text-xs text-white/60">Transaksi</p><p class="font-display text-3xl font-extrabold" x-text="rep.report.summary.orders"></p></div>
          <div class="rounded-3xl bg-brand-500 p-4 text-white"><p class="text-xs text-white/70">Porsi terjual</p><p class="font-display text-3xl font-extrabold" x-text="rep.report.summary.porsi"></p></div>
          <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200"><p class="text-xs text-stone-500">Selesai</p><p class="font-display text-3xl font-extrabold" x-text="rep.report.summary.completed"></p></div>
          <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200"><p class="text-xs text-stone-500">Masih berjalan</p><p class="font-display text-3xl font-extrabold" x-text="rep.report.summary.open"></p></div>
          <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200"><p class="text-xs text-stone-500">Dibatalkan</p><p class="font-display text-3xl font-extrabold" x-text="rep.report.summary.cancelled"></p></div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
          <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
            <h2 class="font-bold">Tempat makan</h2>
            <p class="mt-2 text-sm">🪑 Makan di tempat: <b x-text="rep.report.summary.dine_in"></b> pesanan</p>
            <p class="text-sm">🥡 Bawa pulang: <b x-text="rep.report.summary.takeaway"></b> pesanan</p>
          </div>
          <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
            <h2 class="font-bold">Metode pembayaran (jumlah transaksi)</h2>
            <p class="mt-2 text-sm">Tunai: <b x-text="rep.report.summary.pay_tunai"></b> · QRIS: <b x-text="rep.report.summary.pay_qris"></b> · E-Wallet: <b x-text="rep.report.summary.pay_ewallet"></b></p>
          </div>
          <div x-show="rep.range.period !== 'daily'" class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
            <h2 class="font-bold">Transaksi per hari</h2>
            <p x-show="!rep.report.per_day.length" class="mt-2 text-sm text-stone-500">Belum ada transaksi.</p>
            <div x-show="rep.report.per_day.length" class="mt-3 flex h-24 items-end gap-1" role="img" aria-label="Grafik jumlah transaksi per hari">
              <template x-for="d in rep.report.per_day" :key="d.d"><div class="flex h-full flex-1 flex-col justify-end"><div class="rounded-t bg-brand-500" :style="'height:' + Math.max(6, d.cnt / maxCnt * 100) + '%'" :title="d.d + ': ' + d.cnt + ' transaksi'"></div></div></template>
            </div>
          </div>
        </div>

        <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
          <h2 class="font-bold">Operasional per tenant</h2>
          <div class="mt-2 overflow-x-auto">
            <table class="w-full min-w-[520px] text-left text-sm">
              <thead class="text-xs text-stone-500"><tr><th class="py-2 pr-3">Tenant</th><th class="pr-3">Transaksi</th><th class="pr-3">Porsi</th><th class="pr-3">Selesai</th><th class="pr-3">Batal</th><th class="pr-3">Di tempat</th><th class="pr-3">Bawa pulang</th><th>Tutup kasir</th></tr></thead>
              <tbody>
                <template x-for="t in rep.report.per_tenant" :key="t.id">
                  <tr class="border-t border-stone-100"><td class="py-2 pr-3 font-semibold" x-text="t.name"></td><td class="pr-3" x-text="t.orders"></td><td class="pr-3" x-text="t.porsi"></td><td class="pr-3" x-text="t.completed"></td><td class="pr-3" x-text="t.cancelled"></td><td class="pr-3" x-text="t.dine_in"></td><td class="pr-3" x-text="t.takeaway"></td>
                    <td class="text-xs" x-text="closingText(t.id)"></td></tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
          <h2 class="font-bold">🏆 Menu terlaris (berdasarkan jumlah porsi)</h2>
          <p x-show="!rep.report.top.length" class="mt-2 text-sm text-stone-500">Belum ada data.</p>
          <ol class="mt-3 grid gap-x-8 gap-y-3 md:grid-cols-2"><template x-for="(p, i) in rep.report.top" :key="p.name + p.tenant"><li>
            <div class="flex justify-between gap-2 text-sm"><span><span class="text-stone-400" x-text="(i + 1) + '. '"></span><b x-text="p.name"></b> <span class="text-xs text-stone-500" x-text="p.tenant"></span></span><span class="shrink-0 text-xs text-stone-500" x-text="p.qty + ' porsi · ' + p.percent + '%'"></span></div>
            <div class="mt-1 h-2 overflow-hidden rounded-full bg-stone-100"><div class="h-full rounded-full bg-brand-500" :style="'width:' + p.percent + '%'"></div></div></li></template></ol>
        </div>

        <div class="rounded-3xl bg-white p-5 ring-1 ring-stone-200">
          <h2 class="font-bold">Seluruh transaksi operasional <span class="text-sm font-normal text-stone-400" x-text="'(' + rep.report.transactions.length + ')'"></span></h2>
          <p x-show="!rep.report.transactions.length" class="mt-2 text-sm text-stone-500">Belum ada transaksi pada periode ini.</p>
          <div x-show="rep.report.transactions.length" class="mt-2 overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
              <thead class="text-xs text-stone-500"><tr><th class="py-2 pr-3">Kode</th><th class="pr-3">Waktu</th><th class="pr-3">Tenant</th><th class="pr-3">Tempat</th><th class="pr-3">Bayar</th><th>Status</th></tr></thead>
              <tbody>
                <template x-for="t in rep.report.transactions" :key="t.order_code">
                  <tr class="border-t border-stone-100 align-top"><td class="py-2 pr-3"><b x-text="t.order_code"></b><p class="text-xs text-stone-500" x-text="t.items"></p></td><td class="pr-3 text-xs" x-text="t.created_at.slice(5, 16).replace('-', '/')"></td><td class="pr-3 text-xs" x-text="t.tenant_name"></td><td class="pr-3 text-xs font-semibold" x-text="t.service_label"></td><td class="pr-3 text-xs" x-text="t.payment_label"></td><td class="text-xs" x-text="t.status_label"></td></tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <div x-show="rep.report.notes.length" class="rounded-3xl bg-amber-50 p-5">
          <h2 class="font-bold">💡 Saran inovasi dari tenant</h2>
          <ul class="mt-2 space-y-2"><template x-for="n in rep.report.notes" :key="n.report_date + n.tenant"><li class="rounded-2xl bg-white p-3 text-sm"><p class="text-xs font-bold text-stone-500" x-text="n.tenant + ' · ' + n.report_date"></p><p class="mt-1 whitespace-pre-wrap" x-text="n.innovation_note"></p></li></template></ul>
        </div>
      </div>
    </template>
  </section>

  <!-- ============ QR MEJA ============ -->
  <section x-show="tab === 'qr'">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="font-display text-3xl font-extrabold">QR Code Meja</h1><p class="text-sm text-stone-500">Tempel satu QR di tiap meja. Saat discan, nomor meja otomatis terisi di pesanan dan terbaca oleh tenant.</p></div>
      <a href="print_qr.php" target="_blank" rel="noopener" class="rounded-full bg-char px-4 py-2.5 text-sm font-bold text-white">🖨 Cetak Semua QR Meja</a>
    </div>
    <div class="mt-4 grid gap-4 rounded-3xl bg-white p-5 ring-1 ring-stone-200 sm:grid-cols-3">
      <label class="text-sm font-bold sm:col-span-2">Alamat website (yang bisa dibuka dari HP pelanggan)
        <input type="url" x-model="qr.baseUrl" placeholder="http://192.168.1.10/projekweb075" class="inp mt-1 w-full" maxlength="200">
        <span class="mt-1 block text-xs font-normal text-stone-500">Isi tanpa <code>/index.php</code>. Contoh: <code x-text="qr.suggested"></code></span></label>
      <label class="text-sm font-bold">Jumlah meja
        <input type="number" min="1" max="200" x-model.number="qr.count" class="inp mt-1 w-full"></label>
      <div class="sm:col-span-3 flex flex-wrap items-center gap-3">
        <button type="button" @click="saveQr()" class="rounded-full bg-brand-500 px-5 py-2.5 text-sm font-extrabold text-white">Simpan & buat ulang QR</button>
        <button type="button" x-show="!qr.baseUrl" @click="qr.baseUrl = qr.suggested" class="rounded-full border border-stone-300 px-4 py-2.5 text-sm font-bold">Pakai alamat saat ini</button>
        <span class="text-sm font-semibold text-emerald-700" x-text="qr.msg"></span>
      </div>
      <p x-show="qrLocalWarn" class="sm:col-span-3 rounded-2xl bg-amber-50 p-3 text-sm font-semibold text-amber-900">⚠ Alamat memakai <code>localhost</code>/<code>127.0.0.1</code>, HP pelanggan tidak bisa membukanya. Ganti dengan IP komputer server (mis. 192.168.x.x) atau domain hosting.</p>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
      <template x-for="n in qrList" :key="n.no">
        <figure class="rounded-3xl bg-white p-4 text-center ring-1 ring-stone-200">
          <div class="mx-auto aspect-square w-full max-w-[160px]" x-html="n.svg" role="img" :aria-label="'QR meja ' + n.no"></div>
          <figcaption class="mt-2 font-display text-xl font-extrabold" x-text="'Meja ' + n.no"></figcaption>
        </figure>
      </template>
    </div>
  </section>

  <!-- ============ PENGATURAN ============ -->
  <section x-show="tab === 'settings'" class="max-w-xl">
    <h1 class="font-display text-3xl font-extrabold">Pengaturan</h1>
    <div class="mt-4 rounded-3xl bg-white p-5 ring-1 ring-stone-200">
      <label class="flex cursor-pointer items-start gap-3">
        <input type="checkbox" x-model="autoApprove" @change="saveSettings()" class="mt-1 h-5 w-5 accent-orange-600">
        <span><b>Setujui pendaftaran tenant otomatis</b><br><span class="text-sm text-stone-500">Bila mati, tenant baru berstatus "menunggu" sampai Anda menyetujuinya di tab Tenant.</span></span>
      </label>
      <p x-show="settingsMsg" class="mt-3 text-sm font-semibold text-emerald-700" x-text="settingsMsg"></p>
    </div>
  </section>
</main>

<!-- ============ MODAL MENU ============ -->
<div x-show="menuForm.open" class="fixed inset-0 z-40 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label="Form menu" @keydown.escape.window="menuForm.open = false">
  <div class="absolute inset-0 bg-char/60" @click="menuForm.open = false"></div>
  <form @submit.prevent="saveMenu()" class="relative max-h-[94vh] w-full overflow-y-auto rounded-t-[28px] bg-paper p-5 sm:max-w-lg sm:rounded-[28px]">
    <h2 class="font-display text-2xl font-extrabold" x-text="menuForm.id ? 'Edit menu' : 'Tambah menu baru'"></h2>
    <p x-show="menuForm.error" class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700" role="alert" x-text="menuForm.error"></p>
    <div class="mt-4 space-y-3">
      <div><label class="text-sm font-bold" for="mf-t">Tenant pemilik</label>
        <select id="mf-t" x-model.number="menuForm.tenant_id" required class="inp mt-1"><option value="">— pilih —</option><template x-for="t in tenantOptions" :key="t.id"><option :value="t.id" x-text="t.name"></option></template></select></div>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="text-sm font-bold" for="mf-n">Nama menu</label><input id="mf-n" x-model.trim="menuForm.name" required maxlength="120" class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="mf-c">Kategori</label>
          <select id="mf-c" x-model="menuForm.category" required class="inp mt-1"><template x-for="c in categories" :key="c"><option :value="c" x-text="c"></option></template></select></div>
      </div>
      <div><label class="text-sm font-bold" for="mf-d">Deskripsi singkat</label><textarea id="mf-d" x-model.trim="menuForm.description" rows="2" maxlength="255" class="inp mt-1 resize-none"></textarea></div>
      <div class="grid grid-cols-3 gap-3">
        <div><label class="text-sm font-bold" for="mf-p">Harga normal</label><input id="mf-p" type="number" min="500" step="500" x-model.number="menuForm.price" required class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="mf-pp">Harga promo</label><input id="mf-pp" type="number" min="0" step="500" x-model="menuForm.promo_price" placeholder="opsional" class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="mf-s">Stok</label><input id="mf-s" type="number" min="0" max="9999" x-model.number="menuForm.stock" required class="inp mt-1"></div>
      </div>
      <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm font-semibold">
        <label class="flex items-center gap-2"><input type="checkbox" x-model="menuForm.is_hit" class="h-4 w-4 accent-orange-600"> Menu HITS</label>
        <label class="flex items-center gap-2"><input type="checkbox" x-model="menuForm.is_promo" class="h-4 w-4 accent-orange-600"> Tandai promo</label>
        <label class="flex items-center gap-2"><input type="checkbox" x-model="menuForm.is_available" class="h-4 w-4 accent-orange-600"> Tersedia</label>
      </div>
      <div><label class="text-sm font-bold" for="mf-i">Foto menu <span class="font-normal text-stone-400">(JPG/PNG/WEBP, maks 2 MB)</span></label>
        <input id="mf-i" type="file" accept="image/jpeg,image/png,image/webp" @change="menuForm.file = $event.target.files[0] || null" class="mt-1 block w-full text-sm file:mr-3 file:rounded-full file:border-0 file:bg-char file:px-4 file:py-2 file:text-sm file:font-bold file:text-white">
        <p x-show="menuForm.id" class="mt-1 text-xs text-stone-500">Kosongkan bila tidak ingin mengganti foto.</p></div>
    </div>
    <div class="mt-5 flex gap-2">
      <button type="button" @click="menuForm.open = false" class="flex-1 rounded-full border border-stone-300 py-3 text-sm font-bold">Batal</button>
      <button type="submit" :disabled="menuForm.saving" class="flex-1 rounded-full bg-brand-500 py-3 text-sm font-extrabold text-white disabled:opacity-60" x-text="menuForm.saving ? 'Menyimpan…' : 'Simpan menu'"></button>
    </div>
  </form>
</div>

<!-- ============ MODAL TENANT ============ -->
<div x-show="tenantForm.open" class="fixed inset-0 z-40 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label="Edit tenant" @keydown.escape.window="tenantForm.open = false">
  <div class="absolute inset-0 bg-char/60" @click="tenantForm.open = false"></div>
  <form @submit.prevent="saveTenant()" class="relative max-h-[94vh] w-full overflow-y-auto rounded-t-[28px] bg-paper p-5 sm:max-w-lg sm:rounded-[28px]">
    <h2 class="font-display text-2xl font-extrabold">Edit data tenant</h2>
    <p x-show="tenantForm.error" class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700" role="alert" x-text="tenantForm.error"></p>
    <div class="mt-4 space-y-3">
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="text-sm font-bold" for="tf1">Nama pemilik</label><input id="tf1" x-model.trim="tenantForm.full_name" required class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="tf2">Nama stan</label><input id="tf2" x-model.trim="tenantForm.stall_name" required class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="tf3">Email</label><input id="tf3" type="email" x-model.trim="tenantForm.email" required class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="tf4">No. HP / WhatsApp</label><input id="tf4" x-model.trim="tenantForm.phone" required class="inp mt-1"></div>
      </div>
      <div><label class="text-sm font-bold" for="tf5">NIK / Alamat KTP</label><textarea id="tf5" x-model.trim="tenantForm.address_ktp" rows="2" class="inp mt-1 resize-none"></textarea></div>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="text-sm font-bold" for="tf6">Komisi kantin (%)</label><input id="tf6" type="number" min="0" max="50" step="0.5" x-model.number="tenantForm.commission_percent" class="inp mt-1"></div>
        <div><label class="text-sm font-bold" for="tf7">Password baru <span class="font-normal text-stone-400">(opsional)</span></label><input id="tf7" type="password" x-model="tenantForm.new_password" autocomplete="new-password" class="inp mt-1"></div>
      </div>
    </div>
    <div class="mt-5 flex gap-2">
      <button type="button" @click="tenantForm.open = false" class="flex-1 rounded-full border border-stone-300 py-3 text-sm font-bold">Batal</button>
      <button type="submit" :disabled="tenantForm.saving" class="flex-1 rounded-full bg-brand-500 py-3 text-sm font-extrabold text-white disabled:opacity-60">Simpan</button>
    </div>
  </form>
</div>

<div x-show="toastMsg" x-transition class="fixed left-1/2 top-20 z-50 max-w-[90vw] -translate-x-1/2 rounded-full bg-char px-5 py-3 text-sm font-semibold text-white shadow-xl" role="status" x-text="toastMsg"></div>

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
function admin() {
  const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString();
  const blankMenu = () => ({ open: true, id: 0, tenant_id: '', name: '', category: 'Makanan Berat', description: '', price: 15000, promo_price: '', stock: 20, is_hit: false, is_promo: false, is_available: true, file: null, saving: false, error: '' });
  return {
    tab: 'overview', error: '', toastMsg: '',
    tabs: [{ id: 'overview', label: 'Ringkasan' }, { id: 'menus', label: 'Menu & Stok' }, { id: 'tenants', label: 'Tenant' }, { id: 'report', label: 'Laporan' }, { id: 'qr', label: 'QR Meja' }, { id: 'settings', label: 'Pengaturan' }],
    ov: { today: { orders: 0, porsi: 0, dine_in: 0 }, open: 0, tenants_active: 0, tenants_pending: 0, low_stock: [], top: [] },
    menus: [], tenantOptions: [], categories: [], menuTenantFilter: 0,
    tenants: [], autoApprove: false, settingsMsg: '',
    periods: [{ id: 'daily', label: 'Harian' }, { id: 'weekly', label: 'Mingguan' }, { id: 'monthly', label: 'Bulanan' }], period: 'daily',
    refDate: today.slice(0, 10), refMonth: today.slice(0, 7), rep: null, repTenant: 0, repTenants: [],
    qr: { baseUrl: '', suggested: '', count: 20, msg: '' }, qrList: [],
    menuForm: { open: false }, tenantForm: { open: false },

    async init() { await this.loadOverview(); const h = location.hash.slice(1); if (this.tabs.some(t => t.id === h)) this.go(h); },
    go(id) { this.tab = id; history.replaceState(null, '', '#' + id);
      ({ overview: () => this.loadOverview(), menus: () => this.loadMenus(), tenants: () => this.loadTenants(), report: () => this.loadReport(), qr: () => this.loadQr(), settings: () => this.loadTenants() })[id](); },
    rp(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); },
    toast(m) { this.toastMsg = m; setTimeout(() => this.toastMsg = '', 3000); },
    async api(action, { body, form, qs = '' } = {}) {
      const o = { headers: { 'X-CSRF-Token': CSRF }, cache: 'no-store' };
      if (form) { o.method = 'POST'; o.body = form; }
      else if (body) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
      const r = await fetch('api.php?action=' + action + qs, o);
      if (r.status === 401 || r.status === 403) { location.href = '../index.php'; throw new Error('auth'); }
      return r.json();
    },

    async loadOverview() { const d = await this.api('overview'); if (d.ok) { this.ov = d; this.error = ''; } else this.error = d.error; },

    /* ---- menu ---- */
    get shownMenus() { return this.menus.filter(m => !this.menuTenantFilter || m.tenant_id === this.menuTenantFilter); },
    async loadMenus() { const d = await this.api('menus'); if (d.ok) { this.menus = d.menus.map(m => ({ ...m, edit: m.stock })); this.tenantOptions = d.tenants; this.categories = d.categories; } },
    async openMenuForm(m) {
      if (!this.tenantOptions.length) await this.loadMenus();
      this.menuForm = m ? { ...blankMenu(), id: m.id, tenant_id: m.tenant_id, name: m.name, category: m.category, description: m.description,
        price: m.price, promo_price: m.promo_price ?? '', stock: m.stock, is_hit: m.is_hit, is_promo: m.is_promo, is_available: m.is_available } : blankMenu();
    },
    async saveMenu() {
      const f = this.menuForm; f.saving = true; f.error = '';
      const fd = new FormData();
      ['id', 'tenant_id', 'name', 'category', 'description', 'price', 'promo_price', 'stock'].forEach(k => fd.append(k, f[k] ?? ''));
      ['is_hit', 'is_promo', 'is_available'].forEach(k => fd.append(k, f[k] ? '1' : '0'));
      if (f.file) fd.append('image', f.file);
      try {
        const d = await this.api('save_menu', { form: fd });
        if (d.ok) { f.open = false; this.toast('Menu tersimpan.'); this.loadMenus(); } else f.error = d.error;
      } finally { f.saving = false; }
    },
    async deleteMenu(m) {
      if (!confirm('Hapus menu "' + m.name + '"? Riwayat pesanan lama tetap tersimpan.')) return;
      const d = await this.api('delete_menu', { body: { id: m.id } });
      if (d.ok) { this.toast('Menu dihapus.'); this.loadMenus(); } else this.toast(d.error);
    },
    async saveStock(m) {
      if (!Number.isInteger(m.edit) || m.edit < 0 || m.edit > 9999) { this.toast('Stok harus angka 0-9999.'); return; }
      const d = await this.api('set_stock', { body: { id: m.id, stock: m.edit } });
      if (d.ok) { m.stock = m.edit; this.toast('Stok ' + m.name + ' diperbarui.'); } else this.toast(d.error);
    },

    /* ---- tenant ---- */
    async loadTenants() { const d = await this.api('tenants'); if (d.ok) { this.tenants = d.tenants; this.autoApprove = d.auto_approve; this.loadOverview(); } },
    async setTenantStatus(t, status) {
      const d = await this.api('tenant_status', { body: { user_id: t.user_id, status } });
      if (d.ok) { this.toast('Status ' + t.stall_name + ' diperbarui.'); this.loadTenants(); } else this.toast(d.error);
    },
    openTenantForm(t) { this.tenantForm = { open: true, saving: false, error: '', user_id: t.user_id, full_name: t.full_name, stall_name: t.stall_name, email: t.email, phone: t.phone, address_ktp: t.address_ktp, commission_percent: Number(t.commission_percent), new_password: '' }; },
    async saveTenant() {
      const f = this.tenantForm; f.saving = true; f.error = '';
      try {
        const d = await this.api('save_tenant', { body: f });
        if (d.ok) { f.open = false; this.toast('Data tenant tersimpan.'); this.loadTenants(); } else f.error = d.error;
      } finally { f.saving = false; }
    },
    async deleteTenant(t) {
      if (!confirm('Hapus tenant "' + t.stall_name + '" beserta seluruh menunya? Tindakan ini tidak bisa dibatalkan.')) return;
      const d = await this.api('delete_tenant', { body: { user_id: t.user_id } });
      if (d.ok) { this.toast('Tenant dihapus.'); this.loadTenants(); } else alert(d.error);
    },
    async saveSettings() {
      const d = await this.api('save_settings', { body: { tenant_auto_approve: this.autoApprove } });
      this.settingsMsg = d.ok ? 'Pengaturan tersimpan.' : d.error; setTimeout(() => this.settingsMsg = '', 2500);
    },

    /* ---- laporan gabungan ---- */
    get refParam() { return this.period === 'monthly' ? (this.refMonth || '') + '-01' : this.refDate; },
    setPeriod(p) { this.period = p; this.loadReport(); },
    reportQuery(file) { return file + '?period=' + this.period + '&ref=' + this.refParam + (+this.repTenant ? '&tenant=' + this.repTenant : ''); },
    async loadReport() {
      if (!this.refParam || this.refParam === '-01') return;
      const d = await this.api('report', { qs: '&period=' + this.period + '&ref=' + this.refParam + '&tenant=' + (+this.repTenant || 0) });
      if (d.ok) { this.rep = d; this.repTenants = d.tenants; } else this.toast(d.error);
    },
    get maxCnt() { return Math.max(1, ...((this.rep && this.rep.report.per_day) || []).map(d => d.cnt)); },
    closingText(id) {
      const c = this.rep.report.closing.find(x => x.id === id);
      if (!c) return '-';
      return this.rep.range.period === 'daily' ? (c.closed_days ? '✔ Sudah' : 'Belum') : c.closed_days + ' hari';
    },

    /* ---- QR meja ---- */
    get qrLocalWarn() { return /^https?:\/\/(localhost|127\.0\.0\.1|\[::1\])/i.test(this.qr.baseUrl || this.qr.suggested); },
    async loadQr() {
      const d = await this.api('get_settings');
      if (!d.ok) { this.toast(d.error); return; }
      this.qr.baseUrl = d.public_base_url; this.qr.suggested = d.suggested_base; this.qr.count = d.table_count; this.buildQr();
    },
    buildQr() {
      const base = (this.qr.baseUrl || this.qr.suggested).replace(/\/+$/, '');
      const list = [];
      for (let n = 1; n <= this.qr.count; n++) {
        const q = qrcode(0, 'M'); q.addData(base + '/index.php?meja=' + n); q.make();
        list.push({ no: n, svg: q.createSvgTag({ cellSize: 4, margin: 2, scalable: true }) });
      }
      this.qrList = list;
    },
    async saveQr() {
      const d = await this.api('save_settings', { body: { table_count: this.qr.count, public_base_url: this.qr.baseUrl } });
      if (d.ok) { this.qr.msg = 'Tersimpan.'; this.buildQr(); setTimeout(() => this.qr.msg = '', 2500); } else this.toast(d.error);
    },
  };
}
</script>
</body>
</html>
