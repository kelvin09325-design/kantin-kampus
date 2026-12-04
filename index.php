<?php
declare(strict_types=1);
require __DIR__ . '/config/database.php';
security_headers();
start_secure_session();
$csrf = csrf_token();

/** Kontrol tambah / kurang porsi. __V__ diganti nama variabel menu pada x-for. */
function qty_control(string $v): string
{
    $html = <<<'HTML'
<div class="mt-auto pt-3">
  <button type="button" x-show="qty(__V__.id) === 0" @click="add(__V__)" :disabled="__V__.sold_out"
    class="w-full rounded-full bg-brand-500 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-brand-600 active:scale-95 disabled:cursor-not-allowed disabled:bg-stone-200 disabled:text-stone-400"
    x-text="__V__.sold_out ? 'Habis' : '+ Tambah'"></button>
  <div x-show="qty(__V__.id) > 0" class="flex items-center justify-between rounded-full bg-brand-50 p-1">
    <button type="button" @click="sub(__V__)" aria-label="Kurangi"
      class="grid h-9 w-9 place-items-center rounded-full bg-white text-xl font-bold text-brand-600 shadow-sm transition active:scale-90">&minus;</button>
    <span class="min-w-8 text-center text-base font-extrabold text-char" x-text="qty(__V__.id)"></span>
    <button type="button" @click="add(__V__)" :disabled="qty(__V__.id) >= Math.min(__V__.stock, 20)" aria-label="Tambah"
      class="grid h-9 w-9 place-items-center rounded-full bg-brand-500 text-xl font-bold text-white shadow-sm transition active:scale-90 disabled:bg-stone-300">+</button>
  </div>
</div>
HTML;
    return str_replace('__V__', $v, $html);
}

/** Gambar + emoji cadangan. */
function food_image(string $v, string $cls = 'aspect-[4/3]'): string
{
    $html = <<<'HTML'
<div class="relative __CLS__ overflow-hidden bg-gradient-to-br from-brand-100 to-amber-100">
  <span class="absolute inset-0 grid place-items-center text-5xl" x-text="emojiFor(__V__)" aria-hidden="true"></span>
  <img :src="__V__.image" :alt="__V__.name" loading="lazy" x-show="__V__.image" @error="$el.style.display='none'"
    class="absolute inset-0 h-full w-full object-cover transition duration-500" :class="__V__.sold_out ? 'grayscale opacity-50' : ''">
  <div class="absolute left-2 top-2 flex flex-col items-start gap-1">
    <span x-show="__V__.is_hit" class="rounded-full bg-char/85 px-2.5 py-1 text-[11px] font-bold text-white backdrop-blur">🔥 Paling Laris</span>
    <span x-show="__V__.is_promo" class="rounded-full bg-brand-500 px-2.5 py-1 text-[11px] font-bold text-white" x-text="'⚡ Diskon ' + __V__.discount_pct + '%'"></span>
    <span x-show="__V__.category === 'Paket Hemat'" class="rounded-full bg-amber-400 px-2.5 py-1 text-[11px] font-bold text-char">🍱 Paket Kenyang</span>
  </div>
</div>
HTML;
    return str_replace(['__V__', '__CLS__'], [$v, $cls], $html);
}

function price_block(string $v): string
{
    $html = <<<'HTML'
<div class="flex items-baseline gap-2">
  <span class="font-display text-lg font-extrabold text-char" x-text="rp(__V__.final_price)"></span>
  <span x-show="__V__.promo_price" class="text-xs text-stone-400 line-through" x-text="rp(__V__.price)"></span>
</div>
HTML;
    return str_replace('__V__', $v, $html);
}

function stock_line(string $v): string
{
    $html = <<<'HTML'
<p class="text-xs font-semibold"
   :class="__V__.sold_out ? 'text-red-600' : (__V__.stock <= 5 ? 'text-brand-600' : 'text-emerald-700')"
   x-text="__V__.sold_out ? 'Habis' : 'Tersisa ' + __V__.stock + ' porsi'"></p>
HTML;
    return str_replace('__V__', $v, $html);
}
?><!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="theme-color" content="#E8590C">
  <title>Smart Campus Canteen — Pesan Makanan Kampus</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: { extend: {
        colors: {
          brand: { 50:'#FFF3EA', 100:'#FFE2CC', 200:'#FFC399', 400:'#F7803A', 500:'#E8590C', 600:'#C94A07', 700:'#9E3A06' },
          char: '#1F1B18', paper: '#FAF7F2'
        },
        fontFamily: { display: ['"Bricolage Grotesque"','sans-serif'], sans: ['"DM Sans"','system-ui','sans-serif'] }
      } }
    }
  </script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" defer></script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
  <style>
    [x-cloak]{display:none!important}
    .no-scrollbar::-webkit-scrollbar{display:none}.no-scrollbar{-ms-overflow-style:none;scrollbar-width:none}
    .glass{background:rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border:1px solid rgba(255,255,255,.28)}
    .glass-light{background:rgba(255,255,255,.72);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)}
    .ticket{background:
      radial-gradient(circle at 0 62%, transparent 10px, #fff 11px) left/51% 100% no-repeat,
      radial-gradient(circle at 100% 62%, transparent 10px, #fff 11px) right/51% 100% no-repeat}
    @media (prefers-reduced-motion: reduce){*{animation:none!important;transition-duration:.01ms!important;scroll-behavior:auto!important}}
    :focus-visible{outline:3px solid #E8590C;outline-offset:2px}
  </style>
</head>
<body class="bg-paper font-sans text-char antialiased" x-data="app()" x-init="init()" @keydown.window="onKey($event)" x-cloak>

<!-- ============ HEADER ============ -->
<header class="sticky top-0 z-30 glass-light border-b border-stone-200/70">
  <div class="mx-auto flex h-14 max-w-6xl items-center justify-between px-4">
    <button type="button" @click="logoClick()" class="flex select-none items-center gap-2.5" aria-label="Smart Campus Canteen">
      <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-500 text-lg shadow-sm">🍴</span>
      <span class="font-display text-lg font-extrabold leading-none tracking-tight">Smart Campus<br><span class="text-brand-600">Canteen</span></span>
    </button>
    <div class="flex items-center gap-2">
      <button type="button" x-show="table" @click="cartOpen = true" class="rounded-full bg-brand-50 px-3.5 py-2 text-sm font-bold text-brand-700 ring-1 ring-brand-200" :aria-label="'Meja ' + table + ', buka keranjang'">🪑 Meja <span x-text="table"></span></button>
      <button type="button" x-show="receipts.length" @click="openReceipts(null)"
        class="rounded-full border border-stone-300 bg-white px-3.5 py-2 text-sm font-semibold transition hover:border-brand-500">🧾 Pesanan saya</button>
      <button type="button" @click="cartOpen = true" class="relative rounded-full bg-char px-4 py-2 text-sm font-bold text-white transition active:scale-95">
        🛒 <span class="hidden sm:inline">Keranjang</span>
        <span x-show="count > 0" class="absolute -right-1.5 -top-1.5 grid h-5 min-w-5 place-items-center rounded-full bg-brand-500 px-1 text-[11px]" x-text="count"></span>
      </button>
    </div>
  </div>
</header>

<main class="mx-auto max-w-6xl px-4 pb-32 pt-4">

  <!-- ============ HERO CAROUSEL ============ -->
  <section aria-label="Promo" class="relative"
    @mouseenter="paused = true" @mouseleave="paused = false" @touchstart.passive="paused = true" @touchend.passive="paused = false">
    <div x-ref="slider" @scroll.debounce.80ms="onSlide()" class="no-scrollbar flex snap-x snap-mandatory overflow-x-auto rounded-[28px]">
      <template x-for="(b, i) in banners" :key="b.id">
        <article class="relative min-h-[360px] w-full shrink-0 snap-center overflow-hidden bg-char sm:min-h-[430px]">
          <img :src="b.image" alt="" class="absolute inset-0 h-full w-full object-cover" :loading="i === 0 ? 'eager' : 'lazy'" @error="$el.style.display='none'">
          <div class="absolute inset-0 bg-gradient-to-t from-char/85 via-char/25 to-transparent"></div>
          <div class="absolute inset-x-0 bottom-0 p-4 sm:p-8">
            <div class="glass max-w-xl rounded-3xl p-5 text-white sm:p-7">
              <span class="inline-block rounded-full bg-brand-500 px-3 py-1 text-xs font-bold" x-text="b.badge"></span>
              <h2 class="mt-3 font-display text-3xl font-extrabold leading-[1.05] sm:text-5xl" x-text="b.title"></h2>
              <p class="mt-2 text-sm text-white/85 sm:text-base" x-text="b.subtitle"></p>
              <div class="mt-5 flex items-center gap-3">
                <button type="button" @click="scrollToMenu()" class="rounded-full bg-white px-6 py-3 text-sm font-bold text-char transition hover:bg-brand-100 active:scale-95">Pesan Sekarang</button>
                <span class="text-xs text-white/70 sm:hidden">Geser untuk promo lain ➜</span>
              </div>
            </div>
          </div>
        </article>
      </template>
      <article x-show="!banners.length" class="relative grid min-h-[300px] w-full shrink-0 place-items-center bg-gradient-to-br from-brand-500 to-brand-700 p-8 text-center text-white">
        <div><h2 class="font-display text-4xl font-extrabold">Lapar? Pesan dari kursi kuliahmu.</h2>
        <button type="button" @click="scrollToMenu()" class="mt-5 rounded-full bg-white px-6 py-3 text-sm font-bold text-char">Pesan Sekarang</button></div>
      </article>
    </div>
    <div x-show="banners.length > 1" class="pointer-events-none absolute inset-x-0 top-1/2 hidden -translate-y-1/2 justify-between px-3 sm:flex">
      <button type="button" @click="goSlide(slide - 1)" aria-label="Sebelumnya" class="glass pointer-events-auto grid h-11 w-11 place-items-center rounded-full text-xl text-white">‹</button>
      <button type="button" @click="goSlide(slide + 1)" aria-label="Berikutnya" class="glass pointer-events-auto grid h-11 w-11 place-items-center rounded-full text-xl text-white">›</button>
    </div>
    <div x-show="banners.length > 1" class="mt-3 flex justify-center gap-1.5">
      <template x-for="(b, i) in banners" :key="'d' + b.id">
        <button type="button" @click="goSlide(i)" :aria-label="'Slide ' + (i + 1)" class="h-2 rounded-full transition-all" :class="slide === i ? 'w-7 bg-brand-500' : 'w-2 bg-stone-300'"></button>
      </template>
    </div>
  </section>

  <!-- ============ SKELETON / ERROR ============ -->
  <p x-show="loadError" class="mt-8 rounded-2xl bg-red-50 p-4 text-sm font-semibold text-red-700" x-text="loadError"></p>

  <!-- ============ HITS ============ -->
  <section class="mt-10" x-show="hits.length">
    <div class="mb-3 flex items-end justify-between">
      <h2 class="font-display text-2xl font-extrabold">🔥 Lagi HITS di kampus</h2>
      <span class="text-xs text-stone-500">Paling banyak dipesan</span>
    </div>
    <div class="no-scrollbar -mx-4 flex snap-x gap-4 overflow-x-auto px-4 pb-2">
      <template x-for="m in hits" :key="'h' + m.id">
        <article class="flex w-60 shrink-0 snap-start flex-col overflow-hidden rounded-3xl border border-stone-200 bg-white p-2 shadow-sm">
          <?= food_image('m', 'aspect-[16/10] rounded-2xl') ?>
          <div class="flex flex-1 flex-col px-2 pb-2 pt-3">
            <p class="text-xs text-stone-500" x-text="m.tenant_name"></p>
            <h3 class="font-display text-base font-extrabold leading-tight" x-text="m.name"></h3>
            <?= price_block('m') ?>
            <?= stock_line('m') ?>
            <?= qty_control('m') ?>
          </div>
        </article>
      </template>
    </div>
  </section>

  <!-- ============ PROMO + PAKET (bento) ============ -->
  <div class="mt-10 grid gap-6 lg:grid-cols-2">
    <section x-show="promos.length" class="rounded-[28px] bg-brand-500 p-4 text-white sm:p-5">
      <h2 class="mb-3 font-display text-2xl font-extrabold">⚡ Flash Promo Hari Ini</h2>
      <div class="no-scrollbar -mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1">
        <template x-for="m in promos" :key="'p' + m.id">
          <article class="flex w-52 shrink-0 snap-start flex-col rounded-2xl bg-white p-2 text-char">
            <?= food_image('m', 'aspect-[4/3] rounded-xl') ?>
            <div class="flex flex-1 flex-col px-1.5 pb-1.5 pt-2.5">
              <h3 class="text-sm font-bold leading-tight" x-text="m.name"></h3>
              <p class="text-[11px] text-stone-500" x-text="m.tenant_name"></p>
              <?= price_block('m') ?>
              <?= stock_line('m') ?>
              <?= qty_control('m') ?>
            </div>
          </article>
        </template>
      </div>
    </section>

    <section x-show="paket.length" class="rounded-[28px] bg-char p-4 text-white sm:p-5">
      <h2 class="mb-3 font-display text-2xl font-extrabold">🍱 Paket Makan Mahasiswa</h2>
      <div class="no-scrollbar -mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1">
        <template x-for="m in paket" :key="'k' + m.id">
          <article class="flex w-52 shrink-0 snap-start flex-col rounded-2xl bg-white p-2 text-char">
            <?= food_image('m', 'aspect-[4/3] rounded-xl') ?>
            <div class="flex flex-1 flex-col px-1.5 pb-1.5 pt-2.5">
              <h3 class="text-sm font-bold leading-tight" x-text="m.name"></h3>
              <p class="text-[11px] text-stone-500" x-text="m.tenant_name"></p>
              <?= price_block('m') ?>
              <?= stock_line('m') ?>
              <?= qty_control('m') ?>
            </div>
          </article>
        </template>
      </div>
    </section>
  </div>

  <!-- ============ KATALOG MENU ============ -->
  <section id="menu" class="mt-12 scroll-mt-16">
    <h2 class="font-display text-3xl font-extrabold">Mau makan apa hari ini?</h2>

    <div class="sticky top-14 z-20 -mx-4 mt-3 space-y-2.5 bg-paper/95 px-4 py-3 backdrop-blur">
      <label class="relative block">
        <span class="sr-only">Cari menu atau stan</span>
        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-stone-400">🔍</span>
        <input type="search" x-model.debounce.150ms="search" placeholder="Cari menu atau nama stan…"
          class="w-full rounded-full border border-stone-300 bg-white py-3 pl-11 pr-4 text-sm shadow-sm placeholder:text-stone-400 focus:border-brand-500">
      </label>
      <div class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4" role="tablist" aria-label="Kategori">
        <template x-for="c in categories" :key="c">
          <button type="button" role="tab" :aria-selected="category === c" @click="category = c"
            class="shrink-0 rounded-full px-4 py-2 text-sm font-bold transition"
            :class="category === c ? 'bg-char text-white' : 'bg-white text-stone-600 ring-1 ring-stone-300 hover:ring-brand-500'" x-text="c"></button>
        </template>
      </div>
      <div class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4" aria-label="Filter stan">
        <button type="button" @click="tenantFilter = 0" class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition"
          :class="tenantFilter === 0 ? 'bg-brand-500 text-white' : 'bg-brand-50 text-brand-700'">Semua stan</button>
        <template x-for="t in tenants" :key="t.id">
          <button type="button" @click="tenantFilter = t.id" class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition"
            :class="tenantFilter === t.id ? 'bg-brand-500 text-white' : 'bg-brand-50 text-brand-700'" x-text="t.emoji + ' ' + t.name"></button>
        </template>
      </div>
    </div>

    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4">
      <template x-for="m in filtered" :key="m.id">
        <article class="flex flex-col overflow-hidden rounded-3xl border border-stone-200 bg-white p-2 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
          <?= food_image('m', 'aspect-[4/3] rounded-2xl') ?>
          <div class="flex flex-1 flex-col px-1.5 pb-1.5 pt-3">
            <p class="text-[11px] font-semibold text-brand-600" x-text="m.tenant_name"></p>
            <h3 class="font-display text-[15px] font-extrabold leading-tight sm:text-base" x-text="m.name"></h3>
            <p class="mt-1 line-clamp-2 text-xs text-stone-500" x-text="m.description"></p>
            <div class="mt-2"><?= price_block('m') ?><?= stock_line('m') ?></div>
            <?= qty_control('m') ?>
          </div>
        </article>
      </template>
    </div>
    <div x-show="!filtered.length && !loading" class="mt-6 rounded-3xl border border-dashed border-stone-300 p-10 text-center">
      <p class="text-4xl">🍽️</p>
      <p class="mt-2 font-bold">Menu tidak ditemukan</p>
      <p class="text-sm text-stone-500">Coba kata kunci lain atau pilih "Semua" di kategori dan stan.</p>
    </div>
  </section>
</main>

<footer class="border-t border-stone-200 py-8 text-center text-xs text-stone-500">
  <p>© <?= date('Y') ?> Smart Campus Canteen · Pesan dari mana saja, ambil saat siap.</p>
  <button type="button" @click="openLogin()" aria-label="Akses staf" title="Akses staf"
    class="mx-auto mt-3 block rounded-full p-2 text-sm opacity-15 transition hover:opacity-70 focus:opacity-70">🔒</button>
</footer>

<!-- ============ FLOATING CART ============ -->
<div x-show="count > 0 && !cartOpen" x-transition.opacity class="fixed inset-x-4 bottom-4 z-30 sm:inset-x-auto sm:right-6 sm:w-96" style="padding-bottom:env(safe-area-inset-bottom)">
  <button type="button" @click="cartOpen = true"
    class="flex w-full items-center justify-between rounded-full bg-char px-5 py-3.5 text-white shadow-2xl ring-4 ring-brand-500/30 transition active:scale-[.98]">
    <span class="flex items-center gap-3"><span class="grid h-8 w-8 place-items-center rounded-full bg-brand-500 text-sm font-extrabold" x-text="count"></span><span class="text-sm font-semibold">Lihat keranjang</span></span>
    <span class="font-display text-lg font-extrabold" x-text="rp(total)"></span>
  </button>
</div>

<!-- ============ DRAWER KERANJANG ============ -->
<div x-show="cartOpen" class="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label="Keranjang" @keydown.escape.window="cartOpen = false">
  <div x-show="cartOpen" x-transition.opacity class="absolute inset-0 bg-char/60" @click="cartOpen = false"></div>
  <aside x-show="cartOpen" x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
    x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
    class="absolute inset-y-0 right-0 flex w-full flex-col bg-paper shadow-2xl sm:max-w-md">
    <div class="flex items-center justify-between border-b border-stone-200 px-5 py-4">
      <h2 class="font-display text-2xl font-extrabold">Keranjang</h2>
      <button type="button" @click="cartOpen = false" class="grid h-9 w-9 place-items-center rounded-full bg-stone-200 text-lg" aria-label="Tutup">✕</button>
    </div>

    <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
      <div x-show="!groups.length" class="py-16 text-center">
        <p class="text-5xl">🛒</p><p class="mt-2 font-bold">Keranjang masih kosong</p>
        <p class="text-sm text-stone-500">Tambahkan menu favoritmu dulu ya.</p>
      </div>
      <template x-for="g in groups" :key="g.tenant.id">
        <section class="rounded-2xl bg-white p-3 ring-1 ring-stone-200">
          <h3 class="mb-2 flex items-center justify-between text-sm font-extrabold"><span x-text="g.tenant.emoji + ' ' + g.tenant.name"></span><span class="font-semibold text-stone-500" x-text="rp(g.subtotal)"></span></h3>
          <template x-for="l in g.lines" :key="l.m.id">
            <div class="flex items-center gap-3 border-t border-stone-100 py-2 first:border-0">
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold" x-text="l.m.name"></p>
                <p class="text-xs text-stone-500" x-text="rp(l.m.final_price) + ' × ' + l.qty"></p>
              </div>
              <div class="flex items-center gap-1.5 rounded-full bg-brand-50 p-0.5">
                <button type="button" @click="sub(l.m)" class="grid h-7 w-7 place-items-center rounded-full bg-white font-bold text-brand-600" aria-label="Kurangi">&minus;</button>
                <span class="w-5 text-center text-sm font-extrabold" x-text="l.qty"></span>
                <button type="button" @click="add(l.m)" :disabled="l.qty >= Math.min(l.m.stock, 20)" class="grid h-7 w-7 place-items-center rounded-full bg-brand-500 font-bold text-white disabled:bg-stone-300" aria-label="Tambah">+</button>
              </div>
            </div>
          </template>
        </section>
      </template>

      <form x-show="groups.length" id="checkout" @submit.prevent="checkout()" class="space-y-4 rounded-2xl bg-white p-4 ring-1 ring-stone-200">
        <div>
          <label for="cname" class="text-sm font-bold">Nama pemesan</label>
          <input id="cname" type="text" x-model.trim="form.name" maxlength="60" required autocomplete="name" placeholder="Contoh: Dewi (Teknik Informatika)"
            class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-3 text-sm focus:border-brand-500">
        </div>
        <fieldset>
          <legend class="text-sm font-bold">Makan di mana?</legend>
          <div class="mt-1 grid grid-cols-2 gap-2">
            <label class="cursor-pointer"><input type="radio" name="svc" class="peer sr-only" value="dine_in" x-model="form.service">
              <span class="block rounded-xl border border-stone-300 px-2 py-3 text-center text-xs font-bold transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-700 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">🪑 Makan di tempat</span></label>
            <label class="cursor-pointer"><input type="radio" name="svc" class="peer sr-only" value="takeaway" x-model="form.service">
              <span class="block rounded-xl border border-stone-300 px-2 py-3 text-center text-xs font-bold transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-700 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">🥡 Bawa pulang</span></label>
          </div>
          <div x-show="form.service === 'dine_in'" class="mt-2">
            <label for="ctable" class="text-sm font-bold">Nomor meja</label>
            <input id="ctable" type="number" inputmode="numeric" min="1" :max="tableCount" x-model.number="table" placeholder="Scan QR di meja atau isi manual"
              class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-3 text-sm focus:border-brand-500">
            <p class="mt-1 text-xs" :class="tableFromQr ? 'text-emerald-700 font-semibold' : 'text-stone-500'" x-text="tableFromQr ? '✔ Terdeteksi dari QR di mejamu' : 'Nomor meja 1 sampai ' + tableCount + '. Bisa juga dengan scan QR di meja.'"></p>
          </div>
        </fieldset>
        <fieldset>
          <legend class="text-sm font-bold">Metode pembayaran</legend>
          <div class="mt-1 grid grid-cols-3 gap-2">
            <template x-for="(label, key) in payments" :key="key">
              <label class="cursor-pointer">
                <input type="radio" name="pay" class="peer sr-only" :value="key" x-model="form.payment">
                <span class="block rounded-xl border border-stone-300 px-2 py-3 text-center text-xs font-bold transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-700 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500" x-text="label"></span>
              </label>
            </template>
          </div>
        </fieldset>
        <div>
          <label for="cnotes" class="text-sm font-bold">Catatan pesanan <span class="font-normal text-stone-400">(opsional)</span></label>
          <textarea id="cnotes" x-model="form.notes" maxlength="200" rows="2" placeholder="Jangan pedas, es sedikit"
            class="mt-1 w-full resize-none rounded-xl border border-stone-300 px-3.5 py-3 text-sm focus:border-brand-500"></textarea>
        </div>
        <p x-show="formError" class="rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700" x-text="formError" role="alert"></p>
      </form>
    </div>

    <div x-show="groups.length" class="border-t border-stone-200 bg-white px-5 py-4" style="padding-bottom:max(1rem,env(safe-area-inset-bottom))">
      <div class="mb-3 flex items-center justify-between"><span class="text-sm text-stone-500" x-text="count + ' porsi · ' + groups.length + ' stan'"></span><span class="font-display text-2xl font-extrabold" x-text="rp(total)"></span></div>
      <button type="submit" form="checkout" :disabled="submitting"
        class="w-full rounded-full bg-brand-500 py-3.5 text-base font-extrabold text-white transition hover:bg-brand-600 active:scale-[.98] disabled:opacity-60">
        <span x-text="submitting ? 'Memproses…' : 'Pesan Sekarang'"></span>
      </button>
    </div>
  </aside>
</div>

<!-- ============ MODAL STRUK ============ -->
<div x-show="receiptOpen" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label="Struk pesanan" @keydown.escape.window="receiptOpen = false">
  <div class="absolute inset-0 bg-char/70" @click="receiptOpen = false"></div>
  <div x-show="receiptOpen" x-transition:enter="transition duration-300" x-transition:enter-start="translate-y-8 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
    class="relative max-h-[92vh] w-full overflow-y-auto rounded-t-[28px] bg-paper p-4 sm:max-w-md sm:rounded-[28px]">
    <div class="mb-3 flex items-center justify-between">
      <div>
        <h2 class="font-display text-2xl font-extrabold" x-text="receiptJustOrdered ? 'Pesanan berhasil! 🎉' : 'Pesanan saya'"></h2>
        <p class="text-xs text-stone-500">Tunjukkan kode ke tenant saat pengambilan. Status diperbarui otomatis.</p>
      </div>
      <button type="button" @click="receiptOpen = false" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-stone-200" aria-label="Tutup">✕</button>
    </div>

    <div class="space-y-5">
      <template x-for="r in receiptList" :key="r.order_code">
        <div>
          <div :id="'receipt-' + r.order_code" class="ticket rounded-3xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
            <div class="text-center">
              <p class="text-xs font-semibold text-stone-500" x-text="r.emoji + ' ' + r.tenant_name"></p>
              <p class="mt-1 text-[11px] uppercase tracking-wider text-stone-400">Kode pesanan</p>
              <p class="font-display text-3xl font-extrabold tracking-tight text-brand-600" x-text="r.order_code"></p>
              <span class="mt-2 inline-block rounded-full px-3 py-1 text-xs font-bold" :class="statusInfo(r).cls" x-text="statusInfo(r).label"></span>
            </div>
            <div class="my-4 border-t-2 border-dashed border-stone-200"></div>
            <ul class="space-y-1.5 text-sm">
              <template x-for="it in r.items" :key="it.id">
                <li class="flex justify-between gap-3"><span x-text="it.qty + '× ' + it.name"></span><span class="font-semibold" x-text="rp(it.price * it.qty)"></span></li>
              </template>
            </ul>
            <div class="mt-3 flex justify-between border-t border-stone-200 pt-3 font-extrabold"><span>Total</span><span x-text="rp(r.total)"></span></div>
            <dl class="mt-3 space-y-0.5 text-xs text-stone-500">
              <div class="flex justify-between"><dt>Pemesan</dt><dd class="font-semibold text-char" x-text="r.customer_name"></dd></div>
              <div x-show="r.service_label" class="flex justify-between"><dt>Tempat</dt><dd class="font-semibold text-brand-700" x-text="r.service_label"></dd></div>
              <div class="flex justify-between"><dt>Pembayaran</dt><dd class="font-semibold text-char" x-text="r.payment_label"></dd></div>
              <div class="flex justify-between"><dt>Waktu</dt><dd class="font-semibold text-char" x-text="r.created_at"></dd></div>
              <div x-show="r.notes" class="flex justify-between gap-4"><dt>Catatan</dt><dd class="text-right font-semibold text-char" x-text="r.notes"></dd></div>
            </dl>
          </div>
          <button type="button" @click="saveReceipt(r)" class="mt-2 w-full rounded-full border border-stone-300 bg-white py-2.5 text-sm font-bold transition hover:border-brand-500">⬇️ Simpan struk sebagai gambar</button>
        </div>
      </template>
    </div>
    <button type="button" @click="receiptOpen = false" class="mt-5 w-full rounded-full bg-char py-3 text-sm font-bold text-white">Tutup</button>
  </div>
</div>

<!-- ============ MODAL LOGIN STAF (tersembunyi) ============ -->
<div x-show="login.open" class="fixed inset-0 z-[60] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Akses staf" @keydown.escape.window="login.open = false">
  <div class="absolute inset-0 bg-char/70 backdrop-blur-sm" @click="login.open = false"></div>
  <div x-show="login.open" x-transition class="relative max-h-[94vh] w-full max-w-md overflow-y-auto rounded-[28px] bg-paper p-6 shadow-2xl">
    <button type="button" @click="login.open = false" class="absolute right-4 top-4 grid h-9 w-9 place-items-center rounded-full bg-stone-200" aria-label="Tutup">✕</button>
    <h2 class="font-display text-2xl font-extrabold">Akses Staf</h2>
    <p class="text-sm text-stone-500">Untuk Admin dan Tenant kantin.</p>
    <div class="mt-4 grid grid-cols-2 rounded-full bg-stone-200 p-1 text-sm font-bold">
      <button type="button" @click="login.tab = 'login'; login.msg = ''; login.error = ''" class="rounded-full py-2 transition" :class="login.tab === 'login' ? 'bg-white shadow' : 'text-stone-500'">Masuk</button>
      <button type="button" @click="login.tab = 'register'; login.msg = ''; login.error = ''" class="rounded-full py-2 transition" :class="login.tab === 'register' ? 'bg-white shadow' : 'text-stone-500'">Daftar Tenant</button>
    </div>

    <p x-show="login.error" class="mt-4 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700" role="alert" x-text="login.error"></p>
    <p x-show="login.msg" class="mt-4 rounded-xl bg-emerald-50 p-3 text-sm font-semibold text-emerald-800" x-text="login.msg"></p>

    <form x-show="login.tab === 'login'" @submit.prevent="doLogin()" class="mt-4 space-y-3">
      <div><label for="lemail" class="text-sm font-bold">Email</label>
        <input id="lemail" type="email" x-ref="lemail" x-model.trim="login.email" required autocomplete="username" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-3 text-sm focus:border-brand-500"></div>
      <div><label for="lpass" class="text-sm font-bold">Password</label>
        <input id="lpass" type="password" x-model="login.password" required autocomplete="current-password" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-3 text-sm focus:border-brand-500"></div>
      <button type="submit" :disabled="login.loading" class="w-full rounded-full bg-char py-3.5 text-sm font-extrabold text-white disabled:opacity-60" x-text="login.loading ? 'Memeriksa…' : 'Masuk'"></button>
    </form>

    <form x-show="login.tab === 'register'" @submit.prevent="doRegister()" class="mt-4 space-y-3">
      <div><label for="r1" class="text-sm font-bold">Nama lengkap pemilik</label>
        <input id="r1" type="text" x-model.trim="login.reg.owner_name" required maxlength="100" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm focus:border-brand-500"></div>
      <div><label for="r2" class="text-sm font-bold">Nama stan / tenant</label>
        <input id="r2" type="text" x-model.trim="login.reg.stall_name" required maxlength="100" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm focus:border-brand-500"></div>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label for="r3" class="text-sm font-bold">No. HP / WhatsApp</label>
          <input id="r3" type="tel" inputmode="tel" x-model.trim="login.reg.phone" required placeholder="08xxxxxxxxxx" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm focus:border-brand-500"></div>
        <div><label for="r4" class="text-sm font-bold">Email</label>
          <input id="r4" type="email" x-model.trim="login.reg.email" required autocomplete="email" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm focus:border-brand-500"></div>
      </div>
      <div><label for="r5" class="text-sm font-bold">Alamat / NIK sesuai KTP</label>
        <textarea id="r5" x-model.trim="login.reg.address" required rows="2" maxlength="255" class="mt-1 w-full resize-none rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm focus:border-brand-500"></textarea></div>
      <div><label for="r6" class="text-sm font-bold">Password</label>
        <input id="r6" type="password" x-model="login.reg.password" required minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm focus:border-brand-500">
        <p class="mt-1 text-xs text-stone-500">Minimal 8 karakter, kombinasi huruf dan angka.</p></div>
      <button type="submit" :disabled="login.loading" class="w-full rounded-full bg-brand-500 py-3.5 text-sm font-extrabold text-white disabled:opacity-60" x-text="login.loading ? 'Mengirim…' : 'Daftarkan Stan Saya'"></button>
    </form>
  </div>
</div>

<!-- ============ TOAST ============ -->
<div x-show="toastMsg" x-transition class="fixed left-1/2 top-20 z-[70] -translate-x-1/2 rounded-full bg-char px-5 py-3 text-sm font-semibold text-white shadow-xl" role="status" x-text="toastMsg"></div>

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
const LS = { get(k, d) { try { const v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
             set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} } };

function app() {
  return {
    loading: true, loadError: '',
    menus: [], tenants: [], banners: [],
    cart: LS.get('kantin_cart', {}),
    search: '', category: 'Semua', tenantFilter: 0,
    categories: ['Semua', 'Makanan Berat', 'Minuman', 'Snack', 'Paket Hemat'],
    payments: { tunai: 'Tunai di Kasir', qris: 'QRIS', ewallet: 'E-Wallet' },
    slide: 0, paused: false,
    cartOpen: false, submitting: false, formError: '',
    form: { name: LS.get('kantin_name', ''), payment: 'tunai', notes: '', service: 'takeaway' },
    table: null, tableFromQr: false, tableCount: 20,
    receipts: LS.get('kantin_receipts', []),
    receiptOpen: false, receiptJustOrdered: false, receiptCodes: null,
    toastMsg: '', toastTimer: null,
    clicks: 0, clickTimer: null,
    login: { open: false, tab: 'login', email: '', password: '', loading: false, error: '', msg: '',
             reg: { owner_name: '', stall_name: '', phone: '', email: '', address: '', password: '' } },

    /* ---------- init ---------- */
    async init() {
      await this.loadMenus();
      this.initTable();
      this.$watch('cart', v => LS.set('kantin_cart', v));
      this.$watch('form.name', v => LS.set('kantin_name', v));
      this.$watch('cartOpen', v => this.lockScroll());
      this.$watch('receiptOpen', v => this.lockScroll());
      this.$watch('login.open', v => this.lockScroll());
      const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      setInterval(() => { if (!reduce && !this.paused && this.banners.length > 1 && !document.hidden) this.goSlide((this.slide + 1) % this.banners.length); }, 6000);
      setInterval(() => { if (!document.hidden) this.loadMenus(true); }, 15000);
      setInterval(() => { if (!document.hidden) this.pollStatus(); }, 10000);
      this.pollStatus();
    },
    /* ---------- meja dari QR (?meja=5) ---------- */
    initTable() {
      const q = new URLSearchParams(location.search).get('meja');
      if (q !== null) {
        const n = parseInt(q, 10);
        history.replaceState(null, '', location.pathname);            // rapikan alamat
        if (Number.isInteger(n) && n >= 1 && n <= this.tableCount) {
          this.table = n; this.tableFromQr = true; this.form.service = 'dine_in';
          LS.set('kantin_table', { n, ts: Date.now() });
          this.toast('🪑 Meja ' + n + ' terdeteksi. Pesananmu akan diantar ke sini.');
        } else { this.toast('Nomor meja pada QR tidak dikenal. Isi nomor meja manual saat checkout.'); }
        return;
      }
      const saved = LS.get('kantin_table', null);                      // ingat meja maks. 4 jam
      if (saved && Date.now() - saved.ts < 4 * 3600 * 1000 && saved.n >= 1 && saved.n <= this.tableCount) {
        this.table = saved.n; this.tableFromQr = true; this.form.service = 'dine_in';
      }
    },
    lockScroll() { document.body.classList.toggle('overflow-hidden', this.cartOpen || this.receiptOpen || this.login.open); },

    async loadMenus(silent = false) {
      try {
        const r = await fetch('api/menus.php', { cache: 'no-store' });
        const d = await r.json();
        if (!d.ok) throw new Error(d.error || 'Gagal memuat menu');
        this.menus = d.menus; this.tenants = d.tenants; this.banners = d.banners; this.loadError = '';
        if (d.table_count) this.tableCount = d.table_count;
        this.reconcileCart(silent);
      } catch (e) {
        if (!silent) this.loadError = 'Menu belum bisa dimuat. Pastikan server dan database berjalan, lalu muat ulang halaman.';
      } finally { this.loading = false; }
    },
    reconcileCart(silent) {
      let changed = false; const next = {};
      for (const [id, q] of Object.entries(this.cart)) {
        const m = this.menus.find(x => x.id === +id);
        if (!m || m.sold_out) { changed = true; continue; }
        const n = Math.min(q, m.stock, 20);
        if (n !== q) changed = true;
        if (n > 0) next[id] = n;
      }
      if (changed) { this.cart = next; this.toast('Keranjang disesuaikan dengan stok terbaru.'); }
    },

    /* ---------- util ---------- */
    rp(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); },
    emojiFor(m) { return ({ 'Makanan Berat': '🍛', 'Minuman': '🥤', 'Snack': '🍟', 'Paket Hemat': '🍱' })[m.category] || '🍽️'; },
    toast(msg) { this.toastMsg = msg; clearTimeout(this.toastTimer); this.toastTimer = setTimeout(() => this.toastMsg = '', 2800); },
    headers() { return { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }; },

    /* ---------- cart ---------- */
    qty(id) { return this.cart[id] || 0; },
    add(m) { const q = this.qty(m.id); if (m.sold_out || q >= Math.min(m.stock, 20)) return; this.cart = { ...this.cart, [m.id]: q + 1 }; },
    sub(m) { const q = this.qty(m.id) - 1; const c = { ...this.cart }; if (q <= 0) delete c[m.id]; else c[m.id] = q; this.cart = c; },
    get count() { return Object.values(this.cart).reduce((a, b) => a + b, 0); },
    get lines() { return Object.entries(this.cart).map(([id, qty]) => ({ m: this.menus.find(x => x.id === +id), qty })).filter(l => l.m); },
    get total() { return this.lines.reduce((s, l) => s + l.m.final_price * l.qty, 0); },
    get groups() {
      const g = {};
      for (const l of this.lines) {
        const t = this.tenants.find(x => x.id === l.m.tenant_id) || { id: l.m.tenant_id, name: l.m.tenant_name, emoji: '🍽️' };
        (g[t.id] ||= { tenant: t, lines: [], subtotal: 0 }).lines.push(l);
        g[t.id].subtotal += l.m.final_price * l.qty;
      }
      return Object.values(g);
    },

    /* ---------- daftar turunan ---------- */
    get hits() { return this.menus.filter(m => m.is_hit); },
    get promos() { return this.menus.filter(m => m.is_promo && m.category !== 'Paket Hemat'); },
    get paket() { return this.menus.filter(m => m.category === 'Paket Hemat'); },
    get filtered() {
      const q = this.search.trim().toLowerCase();
      return this.menus.filter(m =>
        (this.category === 'Semua' || m.category === this.category) &&
        (!this.tenantFilter || m.tenant_id === this.tenantFilter) &&
        (!q || (m.name + ' ' + m.tenant_name + ' ' + m.description).toLowerCase().includes(q)));
    },

    /* ---------- carousel ---------- */
    onSlide() { const el = this.$refs.slider; if (el && el.clientWidth) this.slide = Math.round(el.scrollLeft / el.clientWidth); },
    goSlide(i) {
      const n = this.banners.length; if (!n) return;
      i = (i + n) % n; this.slide = i;
      this.$refs.slider.scrollTo({ left: i * this.$refs.slider.clientWidth, behavior: 'smooth' });
    },
    scrollToMenu() { document.getElementById('menu').scrollIntoView({ behavior: 'smooth' }); },

    /* ---------- checkout ---------- */
    async checkout() {
      this.formError = '';
      if (this.form.name.length < 2) { this.formError = 'Isi nama pemesan dulu ya.'; return; }
      const dine = this.form.service === 'dine_in';
      const tn = Number(this.table);
      if (dine && !(Number.isInteger(tn) && tn >= 1 && tn <= this.tableCount)) { this.formError = 'Isi nomor meja 1 sampai ' + this.tableCount + ', atau pilih Bawa pulang.'; return; }
      this.submitting = true;
      try {
        const items = Object.entries(this.cart).map(([id, qty]) => ({ id: +id, qty }));
        const r = await fetch('api/order.php', { method: 'POST', headers: this.headers(),
          body: JSON.stringify({ customer_name: this.form.name, payment_method: this.form.payment, notes: this.form.notes, items,
            service_type: this.form.service, table_no: dine ? tn : null }) });
        const d = await r.json();
        if (!d.ok) { this.formError = d.error || 'Pesanan gagal.'; await this.loadMenus(true); return; }
        this.cart = {}; this.form.notes = ''; this.cartOpen = false;
        if (dine) LS.set('kantin_table', { n: tn, ts: Date.now() });
        this.receipts = [...d.orders, ...this.receipts].slice(0, 20);
        LS.set('kantin_receipts', this.receipts);
        this.openReceipts(d.orders.map(o => o.order_code), true);
        this.loadMenus(true);
      } catch (e) { this.formError = 'Koneksi bermasalah. Coba lagi.'; }
      finally { this.submitting = false; }
    },

    /* ---------- struk ---------- */
    openReceipts(codes, justOrdered = false) { this.receiptCodes = codes; this.receiptJustOrdered = justOrdered; this.receiptOpen = true; this.pollStatus(); },
    get receiptList() { return this.receiptCodes ? this.receipts.filter(r => this.receiptCodes.includes(r.order_code)) : this.receipts; },
    statusInfo(r) {
      const map = {
        pending:    r.is_paid ? { label: 'Menunggu diproses', cls: 'bg-amber-100 text-amber-800' } : { label: 'Menunggu pembayaran', cls: 'bg-amber-100 text-amber-800' },
        processing: { label: 'Sedang disiapkan', cls: 'bg-sky-100 text-sky-800' },
        ready:      { label: 'Siap diambil!', cls: 'bg-emerald-100 text-emerald-800' },
        completed:  { label: 'Selesai', cls: 'bg-stone-200 text-stone-700' },
        cancelled:  { label: 'Dibatalkan', cls: 'bg-red-100 text-red-700' },
      };
      return map[r.status] || map.pending;
    },
    async pollStatus() {
      const active = this.receipts.filter(r => !['completed', 'cancelled'].includes(r.status)).map(r => r.order_code);
      if (!active.length) return;
      try {
        const d = await (await fetch('api/order.php?codes=' + active.join(','), { cache: 'no-store' })).json();
        if (!d.ok) return;
        let changed = false;
        this.receipts = this.receipts.map(r => {
          const s = d.orders[r.order_code];
          if (s && (s.status !== r.status || s.is_paid !== r.is_paid)) {
            changed = true;
            if (s.status === 'ready' && r.status !== 'ready') this.toast('🔔 Pesanan ' + r.order_code + ' siap diambil!');
            return { ...r, status: s.status, is_paid: s.is_paid };
          }
          return r;
        });
        if (changed) LS.set('kantin_receipts', this.receipts);
      } catch (e) {}
    },
    async saveReceipt(r) {
      const el = document.getElementById('receipt-' + r.order_code);
      if (typeof html2canvas === 'undefined') { this.toast('Fitur simpan gambar belum siap. Silakan screenshot layar.'); return; }
      try {
        const canvas = await html2canvas(el, { scale: 2, backgroundColor: '#FAF7F2' });
        canvas.toBlob(blob => {
          const a = document.createElement('a');
          a.href = URL.createObjectURL(blob); a.download = r.order_code + '.png'; a.click();
          setTimeout(() => URL.revokeObjectURL(a.href), 2000);
        });
      } catch (e) { this.toast('Gagal menyimpan gambar. Silakan screenshot layar.'); }
    },

    /* ---------- akses staf tersembunyi ---------- */
    logoClick() {
      this.clicks++; clearTimeout(this.clickTimer);
      if (this.clicks >= 3) { this.clicks = 0; this.openLogin(); return; }
      this.clickTimer = setTimeout(() => { if (this.clicks > 0) window.scrollTo({ top: 0, behavior: 'smooth' }); this.clicks = 0; }, 650);
    },
    onKey(e) { if (e.ctrlKey && e.shiftKey && (e.key === 'L' || e.key === 'l')) { e.preventDefault(); this.openLogin(); } },
    openLogin() { this.login.open = true; this.login.error = ''; this.login.msg = ''; this.$nextTick(() => this.$refs.lemail && this.$refs.lemail.focus()); },
    async doLogin() {
      this.login.loading = true; this.login.error = '';
      try {
        const r = await fetch('auth/login.php', { method: 'POST', headers: this.headers(), body: JSON.stringify({ email: this.login.email, password: this.login.password }) });
        const d = await r.json();
        if (d.ok) { location.href = d.redirect; return; }
        this.login.error = d.error || 'Login gagal.'; this.login.password = '';
      } catch (e) { this.login.error = 'Koneksi bermasalah. Coba lagi.'; }
      finally { this.login.loading = false; }
    },
    async doRegister() {
      this.login.loading = true; this.login.error = ''; this.login.msg = '';
      try {
        const r = await fetch('auth/register_tenant.php', { method: 'POST', headers: this.headers(), body: JSON.stringify(this.login.reg) });
        const d = await r.json();
        if (d.ok) {
          this.login.msg = d.message; this.login.email = this.login.reg.email;
          this.login.reg = { owner_name: '', stall_name: '', phone: '', email: '', address: '', password: '' };
          this.login.tab = 'login';
        } else { this.login.error = d.error || 'Pendaftaran gagal.'; }
      } catch (e) { this.login.error = 'Koneksi bermasalah. Coba lagi.'; }
      finally { this.login.loading = false; }
    },
  };
}
</script>
</body>
</html>
