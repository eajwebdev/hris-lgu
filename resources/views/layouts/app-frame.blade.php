{{--
    Everything the signed-in shell draws inside <body>: the sidebar, the top
    bar, the page banner, the footer, the privacy and confirm dialogs, and the
    toasts. The page's own `hero` and `body` sections are yielded from here;
    a page names what is open beneath its menu entry with
    @section('breadcrumb', 'Maria Santos').

    Included by both layouts/app (pages on Tailwind) and layouts/master (pages
    still on AdminLTE / Bootstrap 4), so every page in the system sits in the
    same frame. Variables come from shell_account().

    .hris-page wraps the page body. layouts/master loads resources/css/shell.css,
    whose utilities are scoped to stop there, so Bootstrap keeps the page body
    and Tailwind keeps the frame. On layouts/app it is an inert wrapper.
    $pageClass adds classes to it (layouts/master passes AdminLTE's `content`).
--}}
{{-- Along the top while the next page loads (resources/css/motion.css). --}}
<div id="navProgress" aria-hidden="true"></div>

{{-- Dims the page behind the off-canvas sidebar on phones --}}
<div id="sidebarBackdrop" class="fixed inset-0 z-30 hidden bg-forest-950/50 drawer:block"></div>

@include('layouts.app-sidebar')

@php
    $crumbs = breadcrumb_trail($menu);
    $isDashboard = request()->routeIs('dashboard');
    $bottomNav = bottom_nav($menu);
@endphp

{{-- print: the frame is chrome; a printed page is only its body.
     Below lg the bottom bar is fixed over the foot of the page, so the page
     keeps that much clear beneath its footer. --}}
<div class="flex min-h-screen flex-col pb-[calc(4rem+env(safe-area-inset-bottom))] transition-[padding] duration-200 lg:pl-68 lg:pb-0 rail:pl-20 print:block print:min-h-0 print:pb-0 print:pl-0">
    {{-- The top bar stays pinned while the page scrolls under it. At the top
         of the page it is clear, sitting on the banner photo; once the page
         has scrolled the shell script marks it data-scrolled and it turns
         solid green. --}}
    <div id="appTopbar" class="sticky top-0 z-20 px-3 transition-[background-color,box-shadow] duration-200 lg:px-5 data-scrolled:bg-forest-950/92 data-scrolled:shadow-lg data-scrolled:shadow-forest-950/20 data-scrolled:backdrop-blur print:hidden">
        @include('layouts.app-topbar')
    </div>

    {{-- The hall stays continuous behind the municipal wash and mayor cutout. --}}
    <section class="shell-banner relative isolate -mt-12 overflow-hidden bg-forest-900 text-white print:hidden {{ $isDashboard ? 'shell-banner--tall' : '' }}">
        <div class="shell-banner-photo pointer-events-none" style="background-image: url('{{ asset('images/mabinay-hall-wide.png') }}')"></div>
        <div class="shell-banner-wash pointer-events-none"></div>
        <img src="{{ asset('Uploads/logo.png') }}" alt="" class="shell-banner-emblem pointer-events-none" aria-hidden="true">
        <svg class="shell-banner-swoosh pointer-events-none" viewBox="0 0 1000 220" preserveAspectRatio="none" aria-hidden="true">
            <path d="M-20 164 C 160 246 320 188 500 198 S 770 225 1020 112" fill="none" stroke="currentColor" stroke-width="3" />
        </svg>
        <img src="{{ asset('template/img/mayor.png') }}" alt="" width="1041" height="1044"
             class="shell-banner-mayor pointer-events-none" aria-hidden="true">

        @if($isDashboard)
            <p class="shell-banner-date"><i class="fas fa-calendar-days" aria-hidden="true"></i>{{ now('Asia/Manila')->format('D, M d, Y') }}</p>
        @endif

        <div class="shell-banner-content px-4 pb-7 sm:px-6 lg:px-8 {{ $isDashboard ? 'pt-16 pb-6' : 'pt-18' }}">
            @if($isDashboard)
                <div class="shell-banner-brand">
                    <div class="flex items-center gap-3">
                        <img src="{{ asset('Uploads/logo.png') }}" alt="Municipality of Mabinay Official Seal" class="size-15 shrink-0 sm:size-16" width="64" height="64">
                        <div class="min-w-0 leading-none">
                            <span class="block font-display text-lg font-semibold sm:text-xl">LG Mabinay</span>
                            <strong class="block font-display text-4xl font-bold tracking-tight sm:text-5xl">HRIS</strong>
                        </div>
                    </div>
                    <p class="mt-2 text-sm leading-snug text-white/95 sm:text-[15px]">Human Resource Information System<br>Municipality of Mabinay</p>
                </div>
            @else
                <nav aria-label="Breadcrumb" class="mb-2">
                    <ol class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 font-medium text-white/90 [text-shadow:0_1px_2px_rgb(0_0_0/.4)]">
                        <li class="shrink-0">
                            <a href="{{ route('dashboard') }}" title="Dashboard" aria-label="Dashboard"
                               class="grid size-6 place-items-center rounded-md transition-colors hover:bg-white/15 focus-visible:outline-2 focus-visible:outline-sun-500">
                                <i class="fas fa-house text-[13px]"></i>
                            </a>
                        </li>

                        @foreach($crumbs as $crumb)
                            @php
                                $isPage = $loop->last && !View::hasSection('breadcrumb');
                            @endphp
                            <li class="flex min-w-0 items-center gap-2">
                                <i class="fas fa-angle-right text-[10px] text-white/60"></i>
                                @if($isPage)
                                    <span aria-current="page" class="truncate text-white">{{ $crumb['label'] }}</span>
                                @elseif($crumb['url'])
                                    <a href="{{ $crumb['url'] }}" class="truncate rounded underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-sun-500">{{ $crumb['label'] }}</a>
                                @else
                                    <span class="truncate">{{ $crumb['label'] }}</span>
                                @endif
                            </li>
                        @endforeach

                        @hasSection('breadcrumb')
                            <li class="flex min-w-0 items-center gap-2">
                                <i class="fas fa-angle-right text-[10px] text-white/60"></i>
                                <span aria-current="page" class="truncate text-white">@yield('breadcrumb')</span>
                            </li>
                        @endif
                    </ol>
                </nav>
                <div class="relative z-10 [text-shadow:0_1px_3px_rgb(0_0_0/.35)]">
                    @hasSection('hero')
                        @yield('hero')
                    @else
                        <h1 class="font-display text-3xl font-bold tracking-tight sm:text-4xl">{{ $title ?? (last($crumbs)['label'] ?? 'HRIS') }}</h1>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <main class="flex-1 px-3 pt-5 pb-10 sm:px-5 print:p-0">
        <div class="hris-page {{ $pageClass ?? '' }}">
            @yield('body')
        </div>
    </main>

    <footer class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 border-t border-line px-4 py-4 text-xs text-ink/55 sm:px-6 print:hidden">
        <p>
            <strong class="font-medium text-ink/75">&copy; {{ now()->year }} Municipality of Mabinay.</strong> All rights reserved.
            <span class="mx-1.5 text-ink/25">|</span>
            <button type="button" data-dialog-open="privacyDialog"
                    class="cursor-pointer font-medium text-forest-700 underline-offset-2 hover:underline">Data Privacy Policy</button>
        </p>
        <p class="hidden sm:block">Managed by <strong class="font-medium text-ink/75">EAJ Web Development Services</strong>.</p>
    </footer>
</div>

{{-- Phones and tablets: a bottom bar instead of the sidebar. The everyday
     pages are tabs (bottom_nav()); "More" slides the full sidebar in as the
     drawer, which is also where everything else in the menu lives. Below the
     drawer's backdrop (z-30), so an open drawer dims it with the page. --}}
@php
    $tab = 'flex h-full w-full cursor-pointer flex-col items-center justify-end gap-1 px-1 pb-2.5 text-[11px] leading-none font-medium transition-[color,transform] duration-150 select-none active:scale-92 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-sun-500 [-webkit-tap-highlight-color:transparent]';
    $tabIdle = 'text-ink/55 hover:text-forest-900';
    $tabOn = 'font-semibold text-forest-900';
    $iconIdle = 'grid size-7 place-items-center text-[17px]';
    // The current tab's icon rises out of the bar in a green disc; the ring
    // in the bar's own colour cuts the notch around it. The negative margin
    // keeps it the height of an idle icon in the row: grown in place, it
    // stretched the row past the bar and pushed every label off the screen.
    $iconOn = 'grid size-12 -mt-5 place-items-center rounded-full bg-forest-900 text-lg text-cream shadow-lg shadow-forest-950/30 ring-4 ring-surface';
@endphp
<nav id="bottomNav" aria-label="Quick navigation"
     class="fixed inset-x-0 bottom-0 z-20 rounded-t-2xl border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] shadow-[0_-6px_24px_rgb(0_0_0/.08)] lg:hidden print:hidden">
    <ul class="mx-auto grid h-16 max-w-xl auto-cols-fr grid-flow-col grid-rows-[4rem]">
        @foreach($bottomNav['items'] as $item)
            <li>
                <a href="{{ $item['url'] }}" title="{{ $item['title'] }}" @if($item['active']) aria-current="page" @endif
                   class="{{ $tab }} {{ $item['active'] ? $tabOn : $tabIdle }}">
                    <span class="{{ $item['active'] ? $iconOn : $iconIdle }}"><i class="{{ $item['icon'] }}"></i></span>
                    <span class="max-w-full truncate">{{ $item['short'] }}</span>
                </a>
            </li>
        @endforeach
        <li>
            <button type="button" data-sheet-open="moreSheet" aria-controls="moreSheet" aria-haspopup="dialog" aria-expanded="false"
                    class="{{ $tab }} {{ $bottomNav['moreActive'] ? $tabOn : $tabIdle }}">
                <span class="{{ $bottomNav['moreActive'] ? $iconOn : $iconIdle }}"><i class="fas fa-table-cells-large"></i></span>
                <span>More</span>
            </button>
        </li>
    </ul>
</nav>

{{-- "More" on a phone: the rest of the menu as a sheet that slides up from
     the bottom, one tile per page (more_menu()). A <dialog>, so it takes
     focus, closes on Escape and leaves the page inert behind it; the shell
     script also closes it on a tap outside or a swipe down, and the slide is
     in resources/css/motion.css. --}}
<dialog id="moreSheet" autofocus tabindex="-1" aria-labelledby="moreSheetTitle"
        class="fixed inset-x-0 outline-none top-auto bottom-0 m-0 max-h-[88dvh] w-full max-w-none overflow-hidden rounded-t-[1.75rem] border-0 bg-paper p-0 text-ink shadow-2xl shadow-forest-950/30 backdrop:bg-forest-950/55 backdrop:backdrop-blur-[2px] lg:hidden print:hidden">
    <div class="flex max-h-[88dvh] flex-col">
        {{-- The handle and the header are where a swipe down starts. --}}
        <div data-sheet-drag class="shrink-0 touch-none px-5 pt-2.5 pb-3">
            <span class="mx-auto block h-1.5 w-12 rounded-full bg-ink/15" aria-hidden="true"></span>
            <div class="mt-3 flex items-center justify-between gap-4">
                <h2 id="moreSheetTitle" class="font-display text-2xl font-bold tracking-tight">Menu</h2>
                <button type="button" data-sheet-close aria-label="Close menu"
                        class="grid size-10 cursor-pointer place-items-center rounded-full bg-ink/6 text-ink/70 transition-colors hover:bg-ink/10 hover:text-ink focus-visible:outline-2 focus-visible:outline-sun-500">
                    <i class="fas fa-xmark text-lg"></i>
                </button>
            </div>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-[calc(1.25rem+env(safe-area-inset-bottom))]">
            {{-- Who is signed in, on the municipal green. --}}
            <div class="relative isolate flex items-center gap-4 overflow-hidden rounded-2xl bg-forest-900 p-4 text-cream shadow-lg shadow-forest-950/20">
                <div class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(circle_at_85%_30%,rgb(121_239_115/.22),transparent_55%)]"></div>
                <img src="{{ $accountPhoto }}" alt="" class="size-14 shrink-0 rounded-full object-cover ring-2 ring-cream/80">
                <div class="min-w-0">
                    <p class="truncate font-display text-lg font-semibold leading-tight">{{ $accountName }}</p>
                    <p class="truncate text-sm text-cream/75">{{ $accountRole }}</p>
                </div>
            </div>

            <h3 class="mt-6 mb-3 text-[11px] font-semibold tracking-[.14em] text-ink/50 uppercase">Pages</h3>
            <ul class="grid grid-cols-4 gap-x-2 gap-y-4 rounded-2xl bg-surface p-3 shadow-sm">
                @foreach(more_menu($menu, $bottomNav) as $page)
                    <li>
                        <a href="{{ $page['url'] }}" @if($page['active']) aria-current="page" @endif
                           class="group flex flex-col items-center gap-1.5 rounded-xl p-1 text-center transition-transform duration-150 active:scale-95 focus-visible:outline-2 focus-visible:outline-sun-500 [-webkit-tap-highlight-color:transparent]">
                            <span class="grid size-14 place-items-center rounded-2xl text-xl transition-shadow {{ $page['tone'] }} {{ $page['active'] ? 'ring-2 ring-forest-600 ring-offset-2 ring-offset-surface' : 'group-hover:shadow-md' }}">
                                <i class="{{ $page['icon'] }}"></i>
                            </span>
                            <span class="line-clamp-2 text-[11.5px] leading-tight font-semibold {{ $page['active'] ? 'text-forest-800' : 'text-ink/80' }}">{{ $page['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>

            <form action="{{ route('logout') }}" method="POST" class="mt-5">
                @csrf
                <button type="submit"
                        class="flex h-12 w-full cursor-pointer items-center justify-center gap-2.5 rounded-2xl border border-red-700/20 bg-surface font-semibold text-red-700 transition-colors hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-sun-500">
                    <i class="fas fa-power-off"></i> Sign out
                </button>
            </form>
        </div>
    </div>
</dialog>

{{-- Privacy notice (layouts/app-privacy). The consent version is shown on
     every page until answered and cannot be dismissed, only accepted or
     declined (declining signs the employee out); the other is the same
     notice to read, opened from the footer. --}}
@if($needsPrivacyConsent)
    @include('layouts.app-privacy', ['consent' => true])
@endif
@include('layouts.app-privacy', ['consent' => false])

{{-- Asked before a form marked data-confirm is sent (layouts/app-scripts):
       data-confirm          the question
       data-confirm-detail   optional line under it
       data-confirm-button   optional wording for the go-ahead button
       data-confirm-danger   present when going ahead destroys something --}}
<dialog id="confirmDialog" aria-labelledby="confirmDialogTitle"
        class="m-auto w-[min(26rem,calc(100vw-2rem))] rounded-2xl border border-line bg-surface p-6 text-ink shadow-2xl shadow-forest-950/25 backdrop:bg-forest-950/60">
    <h2 class="font-display text-xl font-semibold tracking-tight" id="confirmDialogTitle"></h2>
    <p class="mt-2 leading-relaxed text-ink/70" data-confirm-detail></p>

    <div class="mt-6 flex justify-end gap-2">
        <button type="button" data-dialog-close class="h-10 cursor-pointer rounded-xl border border-line px-5 font-medium transition-colors hover:border-ink/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sun-500">Cancel</button>
        <button type="button" data-confirm-yes
                class="h-10 cursor-pointer rounded-xl bg-forest-900 px-5 font-medium text-cream transition-colors hover:bg-forest-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sun-500 data-[danger]:bg-red-700 data-[danger]:text-white data-[danger]:hover:bg-red-800 dark:bg-forest-600 dark:hover:bg-forest-500"></button>
    </div>
</dialog>

{{-- Flash messages. The old shell raised these through toastr. --}}
@php
    $toasts = [];
    foreach (['error' => 'error', 'error1' => 'error', 'success' => 'success'] as $key => $kind) {
        if (session()->has($key)) {
            $toasts[] = ['kind' => $kind, 'lines' => [session($key)]];
        }
    }
    if ($errors->any()) {
        $toasts[] = ['kind' => 'error', 'lines' => $errors->all()];
    }
@endphp
{{-- Always present, even when empty: hrisToast() in the shell script adds
     to it for things that happen without a page load. --}}
<div id="toasts" class="pointer-events-none fixed inset-x-4 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-50 flex flex-col items-end gap-2 sm:inset-x-auto sm:right-6 lg:bottom-6">
    @foreach($toasts as $toast)
        <div data-toast role="{{ $toast['kind'] === 'error' ? 'alert' : 'status' }}"
             class="pointer-events-auto flex w-full items-start gap-3 rounded-xl px-4 py-3 shadow-lg shadow-forest-950/15 sm:w-96 {{ $toast['kind'] === 'error' ? 'bg-red-700 text-white' : 'bg-forest-900 text-cream dark:ring-1 dark:ring-cream/15' }}">
            <i class="fas {{ $toast['kind'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' }} mt-0.5"></i>
            <p class="min-w-0 flex-1 leading-snug">
                @foreach($toast['lines'] as $line)
                    {{ $line }}@if(!$loop->last)<br>@endif
                @endforeach
            </p>
            <button type="button" data-toast-close aria-label="Dismiss" class="-mr-1 cursor-pointer opacity-70 hover:opacity-100">
                <i class="fas fa-xmark"></i>
            </button>
        </div>
    @endforeach
</div>
