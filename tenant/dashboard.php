<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
$user = require_role_page('tenant');
$csrf = csrf_token();
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="robots" content="noindex">
  <title>Dashboard Tenant — <?= e($user['tenant_name']) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: {
      colors: { brand: { 50:'#FFF3EA', 100:'#FFE2CC', 500:'#E8590C', 600:'#C94A07', 700:'#9E3A06' }, char: '#1F1B18', paper: '#FAF7F2' },
      fontFamily: { display: ['"Bricolage Grotesque"','sans-serif'], sans: ['"DM Sans"','system-ui','sans-serif'] } } } }
  </script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
  <style>
    [x-cloak]{display:none!important}
    .no-scrollbar::-webkit-scrollbar{display:none}.no-scrollbar{scrollbar-width:none}
    :focus-visible{outline:3px solid #E8590C;outline-offset:2px}
    @keyframes pulseRing{0%{box-shadow:0 0 0 0 rgba(232,89,12,.55)}100%{box-shadow:0 0 0 14px rgba(232,89,12,0)}}
    .new-order{animation:pulseRing 1.2s ease-out 3}
    @media (prefers-reduced-motion: reduce){*{animation:none!important}}
  </style>
</head>
<body class="bg-paper font-sans text-char antialiased" x-data="tenant()" x-init="init()" x-cloak>

<header class="sticky top-0 z-30 border-b border-stone-200 bg-white/90 backdrop-blur">
  <div class="mx-auto flex h-14 max-w-6xl items-center justify-between px-4">
    <div class="flex items-center gap-2.5">
      <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-500 text-lg">🍴</span>
      <div class="leading-tight">
        <p class="font-display text-base font-extrabold"><?= e($user['tenant_name']) ?></p>
        <p class="text-[11px] text-stone-500">Dashboard Tenant · <?= e($user['full_name']) ?></p>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <button type="button" @click="toggleSound()" class="rounded-full border px-3 py-1.5 text-xs font-bold transition" :class="sound ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-stone-300 text-stone-500'" x-text="sound ? '🔔 Suara aktif' : '🔕 Aktifkan suara'"></button>
      <a href="../index.php" class="hidden rounded-full border border-stone-300 px-3 py-1.5 text-xs font-bold sm:block">Lihat toko</a>
      <form method="post" action="../auth/logout.php">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <button class="rounded-full bg-char px-3.5 py-1.5 text-xs font-bold text-white">Keluar</button>
      </form>
    </div>
  </div>
  <nav class="mx-auto flex max-w-6xl gap-1 px-4" aria-label="Menu dashboard">
    <template x-for="t in tabs" :key="t.id">
      <button type="button" @click="tab = t.id" class="relative border-b-[3px] px-4 py-2.5 text-sm font-bold transition"
        :class="tab === t.id ? 'border-brand-500 text-char' : 'border-transparent text-stone-500 hover:text-char'">
        <span x-text="t.label"></span>
        <span x-show="t.id === 'orders' && counts.pending > 0" class="ml-1 rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px] text-white" x-text="counts.pending"></span>
      </button>
    </template>
  </nav>
</header>

<main class="mx-auto max-w-6xl px-4 py-5">
  <p x-show="error" class="mb-4 rounded-2xl bg-red-50 p-3 text-sm font-semibold text-red-700" role="alert" x-text="error"></p>

  <!-- ================= PESANAN ================= -->
  <section x-show="tab === 'orders'">
    <div class="no-scrollbar mb-4 flex gap-2 overflow-x-auto">
      <template x-for="f in filters" :key="f.id">
        <button type="button" @click="filter = f.id" class="shrink-0 rounded-full px-4 py-2 text-sm font-bold transition"
          :class="filter === f.id ? 'bg-char text-white' : 'bg-white ring-1 ring-stone-300'">
          <span x-text="f.label"></span> <span class="opacity-60" x-text="'(' + countOf(f.id) + ')'"></span>
        </button>
      </template>
    </div>

    <div x-show="!shownOrders.length" class="rounded-3xl border border-dashed border-stone-300 py-16 text-center">
      <p class="text-5xl">🧑‍🍳</p><p class="mt-2 font-bold">Belum ada pesanan di sini</p>
      <p class="text-sm text-stone-500">Pesanan baru muncul otomatis, tidak perlu muat ulang.</p>
    </div>

    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      <template x-for="o in shownOrders" :key="o.id">
        <article class="flex flex-col rounded-3xl bg-white p-4 shadow-sm ring-1 ring-stone-200" :class="fresh.includes(o.id) ? 'new-order ring-2 ring-brand-500' : ''">
          <div class="flex items-start justify-between gap-2">
            <div>
              <p class="font-display text-xl font-extrabold text-brand-600" x-text="o.order_code"></p>
              <p class="text-sm font-semibold" x-text="o.customer_name"></p>
              <p class="text-xs text-stone-500" x-text="timeOf(o.created_at) + ' · ' + o.payment_label"></p>
              <span class="mt-1.5 inline-flex items-center rounded-full px-3 py-1 text-sm font-extrabold" :class="o.service_type === 'dine_in' ? 'bg-char text-white' : 'bg-stone-200 text-stone-700'" x-text="(o.service_type === 'dine_in' ? '🪑 ' : '🥡 ') + o.service_label"></span>
            </div>
            <div class="flex flex-col items-end gap-1">
              <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="badge(o).cls" x-text="badge(o).label"></span>
              <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="o.is_paid ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'" x-text="o.is_paid ? 'Lunas' : 'Belum bayar'"></span>
            </div>
          </div>
          <ul class="mt-3 space-y-1 border-t border-dashed border-stone-200 pt-3 text-sm">
            <template x-for="it in o.items" :key="it.name">
              <li class="flex justify-between gap-3"><span x-text="it.qty + '× ' + it.name"></span><span class="text-stone-500" x-text="rp(it.qty * it.price)"></span></li>
            </template>
          </ul>
          <p x-show="o.notes" class="mt-2 rounded-xl bg-amber-50 p-2.5 text-xs font-semibold text-amber-900" x-text="'📝 ' + o.notes"></p>
          <div class="mt-3 flex items-center justify-between border-t border-stone-100 pt-3"><span class="text-sm text-stone-500">Total</span><span class="font-display text-lg font-extrabold" x-text="rp(o.total)"></span></div>

          <div class="mt-3 flex flex-wrap gap-2" x-show="!['completed','cancelled'].includes(o.status)">
            <button type="button" x-show="!o.is_paid" @click="act(o, 'paid')" class="flex-1 rounded-full bg-emerald-600 px-3 py-2.5 text-sm font-bold text-white active:scale-95">✔ Konfirmasi Lunas</button>
            <button type="button" x-show="o.status === 'pending'" @click="act(o, 'process')" class="flex-1 rounded-full bg-brand-500 px-3 py-2.5 text-sm font-bold text-white active:scale-95">Proses Pesanan</button>
            <button type="button" x-show="o.status === 'processing'" @click="act(o, 'ready')" class="flex-1 rounded-full bg-sky-600 px-3 py-2.5 text-sm font-bold text-white active:scale-95">Siap Diambil</button>
            <button type="button" x-show="o.status === 'ready'" @click="act(o, 'complete')" class="flex-1 rounded-full bg-char px-3 py-2.5 text-sm font-bold text-white active:scale-95">Selesai Diambil</button>
            <button type="button" @click="cancelOrder(o)" class="rounded-full border border-red-300 px-3 py-2.5 text-sm font-bold text-red-700">Batalkan</button>
          </div>
        </article>
      </template>
    </div>
  </section>

  <!-- ================= STOK ================= -->
  <section x-show="tab === 'stock'">
    <div class="mb-3 flex items-center justify-between">
      <h2 class="font-display text-2xl font-extrabold">Stok Harian</h2>
      <button type="button" @click="loadMenus()" class="rounded-full border border-stone-300 px-3 py-1.5 text-xs font-bold">↻ Segarkan</button>
    </div>
    <p x-show="!menus.length" class="rounded-2xl border border-dashed border-stone-300 p-8 text-center text-sm text-stone-500">Belum ada menu. Hubungi Admin untuk menambahkan menu stan Anda.</p>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <template x-for="m in menus" :key="m.id">
        <article class="rounded-3xl bg-white p-3 ring-1 ring-stone-200">
          <div class="flex gap-3">
            <div class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand-100 text-2xl">
              <img x-show="m.image" :src="m.image" alt="" class="h-full w-full object-cover" @error="$el.style.display='none'"><span x-show="!m.image">🍽️</span>
            </div>
            <div class="min-w-0 flex-1">
              <p class="truncate font-bold" x-text="m.name"></p>
              <p class="text-xs text-stone-500" x-text="m.category + ' · ' + rp(m.price)"></p>
              <span class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                :class="(!m.is_available || m.stock === 0) ? 'bg-red-100 text-red-700' : (m.stock <= 5 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800')"
                x-text="(!m.is_available || m.stock === 0) ? 'Sold out' : 'Sisa ' + m.stock + ' porsi'"></span>
            </div>
          </div>
          <div class="mt-3 flex items-center gap-2">
            <label class="sr-only" :for="'st' + m.id">Stok</label>
            <input :id="'st' + m.id" type="number" min="0" max="9999" x-model.number="m.edit" @keydown.enter="saveStock(m)"
              class="w-20 rounded-xl border border-stone-300 px-3 py-2 text-center text-sm font-bold focus:border-brand-500">
            <button type="button" @click="saveStock(m)" class="flex-1 rounded-full bg-brand-500 px-3 py-2 text-sm font-bold text-white active:scale-95">Simpan stok</button>
            <button type="button" @click="soldOut(m)" class="rounded-full border border-red-300 px-3 py-2 text-sm font-bold text-red-700">Sold out</button>
          </div>
        </article>
      </template>
    </div>
  </section>

  <!-- ================= LAPORAN (harian / mingguan / bulanan) ================= -->
  <section x-show="tab === 'report'" class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
      <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="font-display text-2xl font-extrabold">Laporan Penjualan</h2>
          <p class="text-sm text-stone-500" x-text="report ? report.range.label : ''"></p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
          <div class="grid grid-cols-3 rounded-full bg-stone-200 p-1 text-xs font-bold" role="tablist" aria-label="Periode laporan">
            <template x-for="p in periods" :key="p.id">
              <button type="button" role="tab" :aria-selected="period === p.id" @click="setPeriod(p.id)" class="rounded-full px-3.5 py-1.5 transition" :class="period === p.id ? 'bg-white shadow' : 'text-stone-500'" x-text="p.label"></button>
            </template>
          </div>
          <label x-show="period !== 'monthly'" class="text-xs font-bold"><span x-text="period === 'weekly' ? 'Tanggal dalam minggu' : 'Tanggal'"></span>
            <input type="date" x-model="reportDate" :max="today" @change="loadReport()" class="mt-1 block rounded-xl border border-stone-300 px-3 py-2 text-sm font-semibold"></label>
          <label x-show="period === 'monthly'" class="text-xs font-bold">Bulan
            <input type="month" x-model="reportMonth" :max="today.slice(0, 7)" @change="loadReport()" class="mt-1 block rounded-xl border border-stone-300 px-3 py-2 text-sm font-semibold"></label>
        </div>
      </div>

      <template x-if="report">
        <div class="space-y-4">
          <p x-show="report.report.open_orders > 0" class="rounded-2xl bg-amber-50 p-3 text-sm font-semibold text-amber-900">
            ⚠ Masih ada <span x-text="report.report.open_orders"></span> pesanan belum selesai pada periode ini. Pesanan belum lunas tidak dihitung sebagai pendapatan.
          </p>
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-3xl bg-char p-4 text-white sm:col-span-2"><p class="text-xs text-white/60">Pendapatan kotor</p><p class="font-display text-3xl font-extrabold" x-text="rp(report.report.total_gross)"></p></div>
            <div class="rounded-3xl bg-brand-500 p-4 text-white"><p class="text-xs text-white/70" x-text="'Bersih (−' + report.report.commission + '%)'"></p><p class="font-display text-2xl font-extrabold" x-text="rp(report.report.total_net)"></p></div>
            <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200"><p class="text-xs text-stone-500">Transaksi lunas</p><p class="font-display text-3xl font-extrabold" x-text="report.report.total_orders"></p></div>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
              <h3 class="font-bold">Metode pembayaran</h3>
              <div class="mt-3 grid grid-cols-3 gap-2 text-center text-sm">
                <div class="rounded-2xl bg-stone-50 p-2.5"><p class="text-xs text-stone-500">Tunai</p><p class="font-extrabold" x-text="rp(report.report.cash_total)"></p></div>
                <div class="rounded-2xl bg-stone-50 p-2.5"><p class="text-xs text-stone-500">QRIS</p><p class="font-extrabold" x-text="rp(report.report.qris_total)"></p></div>
                <div class="rounded-2xl bg-stone-50 p-2.5"><p class="text-xs text-stone-500">E-Wallet</p><p class="font-extrabold" x-text="rp(report.report.ewallet_total)"></p></div>
              </div>
            </div>
            <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
              <h3 class="font-bold">Tempat makan</h3>
              <div class="mt-3 grid grid-cols-2 gap-2 text-center text-sm">
                <div class="rounded-2xl bg-stone-50 p-2.5"><p class="text-xs text-stone-500">🪑 Makan di tempat</p><p class="font-extrabold" x-text="report.report.dine_in + ' pesanan'"></p></div>
                <div class="rounded-2xl bg-stone-50 p-2.5"><p class="text-xs text-stone-500">🥡 Bawa pulang</p><p class="font-extrabold" x-text="report.report.takeaway + ' pesanan'"></p></div>
              </div>
            </div>
          </div>

          <div x-show="period !== 'daily' && report.report.per_day.length" class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
            <h3 class="font-bold">Pendapatan kotor per hari</h3>
            <div class="mt-3 flex h-32 items-end gap-1" role="img" aria-label="Grafik pendapatan harian">
              <template x-for="d in report.report.per_day" :key="d.d">
                <div class="flex h-full flex-1 flex-col justify-end"><div class="rounded-t bg-brand-500 transition-all hover:bg-brand-700" :style="'height:' + Math.max(4, d.gross / maxDay * 100) + '%'" :title="d.d + ': ' + rp(d.gross) + ' (' + d.cnt + ' transaksi)'"></div></div>
              </template>
            </div>
            <div class="mt-1 flex justify-between text-[11px] text-stone-400"><span x-text="report.report.per_day[0].d.slice(8) + '/' + report.report.per_day[0].d.slice(5, 7)"></span><span x-text="report.report.per_day[report.report.per_day.length - 1].d.slice(8) + '/' + report.report.per_day[report.report.per_day.length - 1].d.slice(5, 7)"></span></div>
          </div>

          <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
            <h3 class="font-bold">🏆 Produk paling laku</h3>
            <p x-show="!report.report.top_products.length" class="mt-2 text-sm text-stone-500">Belum ada penjualan lunas pada periode ini.</p>
            <ol class="mt-3 space-y-3">
              <template x-for="(p, i) in report.report.top_products" :key="p.name">
                <li>
                  <div class="flex items-baseline justify-between gap-3 text-sm">
                    <span class="font-semibold"><span class="text-stone-400" x-text="(i + 1) + '. '"></span><span x-text="p.name"></span></span>
                    <span class="shrink-0 text-xs text-stone-500" x-text="p.qty + ' porsi · ' + rp(p.revenue) + ' · ' + p.percent + '%'"></span>
                  </div>
                  <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-stone-100"><div class="h-full rounded-full bg-brand-500 transition-all duration-700" :style="'width:' + p.percent + '%'"></div></div>
                </li>
              </template>
            </ol>
          </div>

          <div class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
            <h3 class="font-bold">Daftar transaksi <span class="text-sm font-normal text-stone-400" x-text="'(' + report.report.transactions.length + ')'"></span></h3>
            <p x-show="!report.report.transactions.length" class="mt-2 text-sm text-stone-500">Belum ada transaksi.</p>
            <div x-show="report.report.transactions.length" class="mt-2 overflow-x-auto">
              <table class="w-full min-w-[560px] text-left text-sm">
                <thead class="text-xs text-stone-500"><tr><th class="py-2 pr-3">Kode</th><th class="pr-3">Waktu</th><th class="pr-3">Tempat</th><th class="pr-3">Bayar</th><th class="pr-3">Status</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                  <template x-for="t in report.report.transactions" :key="t.order_code">
                    <tr class="border-t border-stone-100 align-top">
                      <td class="py-2 pr-3"><b x-text="t.order_code"></b><p class="text-xs text-stone-500" x-text="t.customer_name + ' · ' + t.items"></p></td>
                      <td class="pr-3 text-xs" x-text="t.created_at.slice(5, 16).replace('-', '/')"></td>
                      <td class="pr-3 text-xs font-semibold" x-text="t.service_label"></td>
                      <td class="pr-3 text-xs" x-text="t.payment_label + (t.is_paid ? ' · lunas' : '')"></td>
                      <td class="pr-3 text-xs" x-text="t.status_label"></td>
                      <td class="text-right font-bold" x-text="rp(t.total)"></td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
          </div>

          <form x-show="report.can_close" @submit.prevent="submitReport()" class="rounded-3xl bg-white p-4 ring-1 ring-stone-200">
            <label for="note" class="font-bold">💡 Catatan & saran inovasi untuk Bos</label>
            <p class="text-xs text-stone-500">Contoh: menu baru yang cocok dengan tren hari ini, promo yang efektif, keluhan pelanggan. Admin hanya menerima catatan ini, bukan angka pendapatanmu.</p>
            <textarea id="note" x-model="note" rows="4" maxlength="2000" class="mt-2 w-full rounded-2xl border border-stone-300 px-3.5 py-3 text-sm focus:border-brand-500" placeholder="Ayam geprek laku keras, usul tambah varian level pedas dan paket geprek + es teh."></textarea>
            <p class="mt-1 text-right text-xs text-stone-400" x-text="note.length + '/2000'"></p>
            <p x-show="report.saved" class="mt-1 text-xs font-semibold text-emerald-700" x-text="'Terakhir disimpan: ' + (report.saved ? report.saved.updated_at : '')"></p>
            <button type="submit" :disabled="saving" class="mt-3 w-full rounded-full bg-char py-3.5 text-sm font-extrabold text-white active:scale-[.99] disabled:opacity-60" x-text="saving ? 'Menyimpan…' : (report.saved ? 'Perbarui Laporan' : 'Tutup Kasir & Simpan Laporan')"></button>
            <p x-show="okMsg" class="mt-3 rounded-xl bg-emerald-50 p-3 text-sm font-semibold text-emerald-800" x-text="okMsg"></p>
          </form>
          <p x-show="!report.can_close" class="rounded-2xl bg-stone-100 p-3 text-sm text-stone-600">Tutup kasir dan kirim catatan ke Admin dilakukan pada tampilan <b>Harian</b>.</p>
        </div>
      </template>
    </div>

    <aside>
      <h3 class="font-display text-lg font-extrabold">Riwayat tutup kasir</h3>
      <p x-show="!history.length" class="mt-2 text-sm text-stone-500">Belum ada laporan yang disimpan.</p>
      <ul class="mt-2 space-y-2">
        <template x-for="h in history" :key="h.report_date">
          <li>
            <button type="button" @click="openDay(h.report_date)" class="w-full rounded-2xl bg-white p-3 text-left ring-1 ring-stone-200 transition hover:ring-brand-500">
              <p class="text-sm font-bold" x-text="h.label"></p>
              <p class="text-xs text-stone-500" x-text="h.total_orders + ' transaksi · ' + rp(h.total_gross)"></p>
            </button>
          </li>
        </template>
      </ul>
    </aside>
  </section>
</main>

<div x-show="toastMsg" x-transition class="fixed left-1/2 top-20 z-50 max-w-[90vw] -translate-x-1/2 rounded-full bg-char px-5 py-3 text-sm font-semibold text-white shadow-xl" role="status" x-text="toastMsg"></div>

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
function tenant() {
  return {
    tab: 'orders', tabs: [{ id: 'orders', label: 'Pesanan' }, { id: 'stock', label: 'Stok' }, { id: 'report', label: 'Laporan' }],
    periods: [{ id: 'daily', label: 'Harian' }, { id: 'weekly', label: 'Mingguan' }, { id: 'monthly', label: 'Bulanan' }], period: 'daily', reportMonth: '',
    filters: [{ id: 'active', label: 'Aktif' }, { id: 'pending', label: 'Menunggu' }, { id: 'processing', label: 'Disiapkan' }, { id: 'ready', label: 'Siap Diambil' }, { id: 'completed', label: 'Selesai' }, { id: 'cancelled', label: 'Batal' }],
    filter: 'active', orders: [], menus: [], error: '', toastMsg: '', first: true, fresh: [], seen: new Set(),
    sound: false, audio: null, flashTimer: null,
    today: new Date(new Date().getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10),
    reportDate: '', report: null, note: '', history: [], saving: false, okMsg: '',

    async init() {
      this.reportDate = this.today; this.reportMonth = this.today.slice(0, 7);
      await this.loadOrders();
      this.loadMenus(); this.loadReport(); this.loadHistory();
      setInterval(() => { if (!document.hidden) this.loadOrders(); }, 5000);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) { document.title = 'Dashboard Tenant'; this.loadOrders(); } });
    },
    async api(action, opts = {}) {
      const o = { method: opts.body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, cache: 'no-store' };
      if (opts.body) o.body = JSON.stringify(opts.body);
      const r = await fetch('api.php?action=' + action + (opts.qs || ''), o);
      if (r.status === 401) { location.href = '../index.php'; throw new Error('expired'); }
      return r.json();
    },
    rp(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); },
    timeOf(s) { return s.slice(11, 16) + (s.slice(0, 10) !== this.today ? ' (' + s.slice(5, 10).split('-').reverse().join('/') + ')' : ''); },
    toast(m) { this.toastMsg = m; setTimeout(() => this.toastMsg = '', 3000); },

    /* ---------- pesanan ---------- */
    async loadOrders() {
      try {
        const d = await this.api('orders');
        if (!d.ok) { this.error = d.error; return; }
        this.error = '';
        const newOnes = d.orders.filter(o => !this.seen.has(o.id));
        d.orders.forEach(o => this.seen.add(o.id));
        this.orders = d.orders;
        if (!this.first && newOnes.length) this.notifyNew(newOnes);
        this.first = false;
      } catch (e) { if (e.message !== 'expired') this.error = 'Koneksi terputus, mencoba lagi…'; }
    },
    notifyNew(list) {
      this.fresh = list.map(o => o.id); setTimeout(() => this.fresh = [], 8000);
      this.toast('🔔 ' + list.length + ' pesanan baru: ' + list.map(o => o.service_label).join(', '));
      this.beep();
      if (document.hidden) { clearInterval(this.flashTimer); let on = false; this.flashTimer = setInterval(() => { document.title = (on = !on) ? '🔔 PESANAN BARU!' : 'Dashboard Tenant'; }, 900); }
    },
    toggleSound() {
      this.sound = !this.sound;
      if (this.sound) { this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)(); this.audio.resume(); this.beep(); }
    },
    beep() {
      if (!this.sound || !this.audio) return;
      const t = this.audio.currentTime;
      [880, 1175].forEach((f, i) => {
        const o = this.audio.createOscillator(), g = this.audio.createGain();
        o.type = 'sine'; o.frequency.value = f; o.connect(g); g.connect(this.audio.destination);
        g.gain.setValueAtTime(0.0001, t + i * .18); g.gain.exponentialRampToValueAtTime(.25, t + i * .18 + .02); g.gain.exponentialRampToValueAtTime(.0001, t + i * .18 + .16);
        o.start(t + i * .18); o.stop(t + i * .18 + .18);
      });
    },
    countOf(f) { return this.orders.filter(o => this.match(o, f)).length; },
    match(o, f) { return f === 'active' ? ['pending', 'processing', 'ready'].includes(o.status) : o.status === f; },
    get shownOrders() { return this.orders.filter(o => this.match(o, this.filter)); },
    get counts() { return { pending: this.orders.filter(o => o.status === 'pending').length }; },
    badge(o) {
      return ({ pending: { label: 'Menunggu', cls: 'bg-amber-100 text-amber-800' }, processing: { label: 'Disiapkan', cls: 'bg-sky-100 text-sky-800' },
        ready: { label: 'Siap diambil', cls: 'bg-emerald-100 text-emerald-800' }, completed: { label: 'Selesai', cls: 'bg-stone-200 text-stone-700' },
        cancelled: { label: 'Dibatalkan', cls: 'bg-red-100 text-red-700' } })[o.status];
    },
    async act(o, doIt) {
      const d = await this.api('order_status', { body: { id: o.id, do: doIt } });
      if (!d.ok) this.toast(d.error);
      await this.loadOrders();
    },
    async cancelOrder(o) {
      if (!confirm('Batalkan pesanan ' + o.order_code + '? Stok akan dikembalikan.')) return;
      await this.act(o, 'cancel');
    },

    /* ---------- stok ---------- */
    async loadMenus() {
      const d = await this.api('menus');
      if (d.ok) this.menus = d.menus.map(m => ({ ...m, edit: m.stock }));
    },
    async saveStock(m) {
      if (!Number.isInteger(m.edit) || m.edit < 0 || m.edit > 9999) { this.toast('Stok harus angka 0-9999.'); return; }
      const d = await this.api('update_stock', { body: { id: m.id, stock: m.edit, is_available: m.edit > 0 } });
      if (d.ok) { m.stock = m.edit; m.is_available = m.edit > 0; this.toast('Stok ' + m.name + ' diperbarui.'); } else this.toast(d.error);
    },
    async soldOut(m) {
      const d = await this.api('sold_out', { body: { id: m.id } });
      if (d.ok) { m.stock = 0; m.edit = 0; m.is_available = false; this.toast(m.name + ' ditandai sold out.'); }
    },

    /* ---------- laporan ---------- */
    setPeriod(p) { this.period = p; this.loadReport(); },
    openDay(d) { this.period = 'daily'; this.reportDate = d; this.loadReport(); },
    async loadReport() {
      this.okMsg = '';
      const ref = this.period === 'monthly' ? (this.reportMonth || this.today.slice(0, 7)) + '-01' : this.reportDate;
      if (!ref) return;
      const d = await this.api('report', { qs: '&period=' + this.period + '&ref=' + ref });
      if (!d.ok) { this.toast(d.error); return; }
      this.report = d; this.note = d.saved && d.saved.innovation_note ? d.saved.innovation_note : '';
    },
    get maxDay() { return Math.max(1, ...((this.report && this.report.report.per_day) || []).map(d => d.gross)); },
    async loadHistory() { const d = await this.api('report_history'); if (d.ok) this.history = d.history; },
    async submitReport() {
      if (!confirm('Tutup kasir dan kirim catatan ' + this.report.range.label + ' ke Admin?')) return;
      this.saving = true; this.okMsg = '';
      try {
        const d = await this.api('submit_report', { body: { date: this.reportDate, note: this.note } });
        if (d.ok) { this.okMsg = d.message; await this.loadReport(); this.loadHistory(); this.okMsg = d.message; } else this.toast(d.error);
      } finally { this.saving = false; }
    },
  };
}
</script>
</body>
</html>
