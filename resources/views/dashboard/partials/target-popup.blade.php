    @if ($todayTarget)
        @php $tt = $todayTarget; @endphp
        <div x-data="{ open: true }" x-show="open" x-cloak x-transition.opacity @open-target.window="open = true" @keydown.escape.window="open = false"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" @click.self="open = false" role="dialog" aria-modal="true" aria-label="Target hari ini">
            <div class="w-full max-w-sm overflow-hidden rounded-3xl bg-white text-center shadow-2xl">
                <div class="bg-[#161414] px-6 pb-6 pt-7 text-white">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-white/50">{{ $tt['from_bep'] ? 'Target BEP hari ini' : 'Target hari ini' }}</p>
                    <p class="mt-1 text-[12px] text-white/50">{{ $tt['date_label'] }}</p>
                    @if ($tt['reached'])
                        <p class="mt-4 text-[2.6rem] font-bold leading-none text-[#7ee2a8]">Tercapai!</p>
                        <p class="mt-2 text-[13px] text-white/70">{{ qty($tt['cups']) }} cup terjual dari target {{ qty($tt['target']) }} cup.</p>
                    @else
                        <p class="mt-4 text-[3.4rem] font-bold leading-none tabular-nums">{{ qty($tt['remaining']) }}</p>
                        <p class="mt-1 text-[15px] font-medium text-white/80">cup lagi untuk capai target</p>
                    @endif
                </div>
                <div class="px-6 py-5">
                    <div class="flex justify-between text-[12px] text-muted">
                        <span>Terjual <b class="text-heading">{{ qty($tt['cups']) }}</b> cup</span>
                        <span>Target <b class="text-heading">{{ qty($tt['target']) }}</b> cup</span>
                    </div>
                    <div class="mt-2 h-3 overflow-hidden rounded-full bg-[#f3eee8]">
                        <div class="h-full rounded-full {{ $tt['reached'] ? 'bg-[#16a34a]' : 'bg-brand' }}" style="width: {{ $tt['percent'] }}%"></div>
                    </div>
                    @if ($tt['from_bep'])
                        <p class="mt-3 text-[12px] text-muted">Minimal {{ qty($tt['target']) }} cup per hari supaya cafe tidak rugi.</p>
                    @endif
                    @if (! $tt['reached'])
                        <p class="mt-4 rounded-xl bg-[#faf7f3] px-4 py-3 text-[13px] text-heading">
                            @if ($tt['per_hour'])
                                Sisa {{ str_replace('.', ',', (string) $tt['hours_left']) }} jam sampai tutup {{ $tt['closing'] }}, sekitar <b>{{ $tt['per_hour'] }} cup per jam</b>.
                            @else
                                Jam operasional hari ini sudah selesai.
                            @endif
                        </p>
                    @endif
                    <button type="button" class="mt-4 w-full rounded-2xl bg-brand py-3 text-[15px] font-bold text-white hover:bg-brand-dark" @click="open = false">{{ $tt['reached'] ? 'Mantap, lanjutkan!' : 'Siap, kejar target!' }}</button>
                </div>
            </div>
        </div>
    @endif
