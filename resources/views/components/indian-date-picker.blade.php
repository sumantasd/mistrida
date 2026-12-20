@props([
    'id' => 'dob-picker',
    'model' => 'dob',
    'placeholder' => 'DD/MM/YYYY',
    'inputClass' => 'w-full rounded-xl border border-slate-200 bg-white pl-3.5 pr-11 py-2.5 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:outline-none',
])

<div class="relative" data-indian-datepicker data-picker-id="{{ $id }}">
    <div class="relative flex items-center">
        <input
            id="{{ $id }}"
            type="text"
            inputmode="numeric"
            maxlength="10"
            autocomplete="bday"
            placeholder="{{ $placeholder }}"
            wire:model="{{ $model }}"
            data-idp-input
            class="{{ $inputClass }}"
        />
        <button
            type="button"
            data-idp-toggle
            aria-label="Open calendar"
            class="absolute right-2.5 w-8 h-8 inline-flex items-center justify-center rounded-lg text-[#0A2540]/70 hover:text-[#FF6B00] hover:bg-[#FFF1E6] transition cursor-pointer"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
            </svg>
        </button>
    </div>

    <div
        data-idp-panel
        class="hidden absolute left-0 mt-2 w-full min-w-[272px] max-w-[320px] rounded-2xl bg-white border border-slate-200 shadow-xl p-3.5 z-50"
        role="dialog"
        aria-label="Date of Birth Calendar"
    >
        <div class="flex items-center justify-between gap-1.5 mb-3">
            <button type="button" data-idp-prev class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-[#F5F8FC] hover:bg-slate-200 text-[#0A2540] text-xs font-bold cursor-pointer" aria-label="Previous month">&lsaquo;</button>
            <div class="flex items-center gap-1.5 flex-1 justify-center">
                <select data-idp-month class="rounded-lg border border-slate-200 bg-[#F5F8FC] px-2 py-1 text-xs font-bold text-[#0A2540] focus:outline-none"></select>
                <select data-idp-year class="rounded-lg border border-slate-200 bg-[#F5F8FC] px-2 py-1 text-xs font-bold text-[#0A2540] focus:outline-none"></select>
            </div>
            <button type="button" data-idp-next class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-[#F5F8FC] hover:bg-slate-200 text-[#0A2540] text-xs font-bold cursor-pointer" aria-label="Next month">&rsaquo;</button>
        </div>

        <div class="grid grid-cols-7 text-center text-[10px] font-extrabold uppercase text-slate-400 mb-1.5">
            <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
        </div>

        <div data-idp-days class="grid grid-cols-7 gap-1 text-center text-xs"></div>
    </div>
</div>

@once
<script>
(() => {
    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    function parseDMY(str) {
        const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec((str || '').trim());
        if (!m) return null;
        const d = parseInt(m[1], 10), mo = parseInt(m[2], 10), y = parseInt(m[3], 10);
        const dt = new Date(y, mo - 1, d);
        if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) return null;
        return dt;
    }

    function initPickers() {
        document.querySelectorAll('[data-indian-datepicker]').forEach((root) => {
            if (root.dataset.idpInit === '1') return;
            root.dataset.idpInit = '1';

            const input = root.querySelector('[data-idp-input]');
            const toggle = root.querySelector('[data-idp-toggle]');
            const panel = root.querySelector('[data-idp-panel]');
            const monthSel = root.querySelector('[data-idp-month]');
            const yearSel = root.querySelector('[data-idp-year]');
            const prevBtn = root.querySelector('[data-idp-prev]');
            const nextBtn = root.querySelector('[data-idp-next]');
            const daysGrid = root.querySelector('[data-idp-days]');

            const today = new Date();
            today.setHours(0, 0, 0, 0);

            let viewDate = parseDMY(input.value) || new Date(1998, 0, 1);

            MONTHS.forEach((name, idx) => {
                const opt = document.createElement('option');
                opt.value = String(idx);
                opt.textContent = name;
                monthSel.appendChild(opt);
            });

            for (let y = today.getFullYear(); y >= 1925; y--) {
                const opt = document.createElement('option');
                opt.value = String(y);
                opt.textContent = String(y);
                yearSel.appendChild(opt);
            }

            function render() {
                const year = viewDate.getFullYear();
                const month = viewDate.getMonth();
                monthSel.value = String(month);
                yearSel.value = String(year);

                const selected = parseDMY(input.value);
                const firstDay = new Date(year, month, 1).getDay();
                const totalDays = new Date(year, month + 1, 0).getDate();

                daysGrid.innerHTML = '';
                for (let i = 0; i < firstDay; i++) {
                    daysGrid.appendChild(document.createElement('span'));
                }

                for (let d = 1; d <= totalDays; d++) {
                    const cellDate = new Date(year, month, d);
                    const isFuture = cellDate > today;
                    const isSelected = selected && selected.getFullYear() === year && selected.getMonth() === month && selected.getDate() === d;

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.textContent = String(d);
                    btn.disabled = isFuture;
                    btn.className = isFuture
                        ? 'h-8 rounded-lg text-slate-300 cursor-not-allowed'
                        : isSelected
                            ? 'h-8 rounded-lg bg-[#FF6B00] text-white font-extrabold cursor-pointer'
                            : 'h-8 rounded-lg text-[#0A2540] font-semibold hover:bg-[#FFF1E6] hover:text-[#FF6B00] cursor-pointer';

                    if (!isFuture) {
                        btn.addEventListener('click', () => {
                            const dd = String(d).padStart(2, '0');
                            const mm = String(month + 1).padStart(2, '0');
                            input.value = `${dd}/${mm}/${year}`;
                            input.dispatchEvent(new Event('input', { bubbles: true }));
                            panel.classList.add('hidden');
                        });
                    }
                    daysGrid.appendChild(btn);
                }
            }

            function openPanel() {
                const parsed = parseDMY(input.value);
                if (parsed) viewDate = parsed;
                render();
                panel.classList.remove('hidden');
            }

            input.addEventListener('click', openPanel);
            toggle.addEventListener('click', (e) => {
                e.stopPropagation();
                panel.classList.contains('hidden') ? openPanel() : panel.classList.add('hidden');
            });

            input.addEventListener('input', () => {
                const digits = input.value.replace(/\D/g, '').slice(0, 8);
                let formatted = digits;
                if (digits.length > 4) formatted = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
                else if (digits.length > 2) formatted = `${digits.slice(0, 2)}/${digits.slice(2)}`;
                if (input.value !== formatted) input.value = formatted;
            });

            monthSel.addEventListener('change', () => {
                viewDate = new Date(parseInt(yearSel.value, 10), parseInt(monthSel.value, 10), 1);
                render();
            });
            yearSel.addEventListener('change', () => {
                viewDate = new Date(parseInt(yearSel.value, 10), parseInt(monthSel.value, 10), 1);
                render();
            });
            prevBtn.addEventListener('click', () => {
                viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() - 1, 1);
                render();
            });
            nextBtn.addEventListener('click', () => {
                viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 1);
                render();
            });

            document.addEventListener('click', (e) => {
                if (!root.contains(e.target)) panel.classList.add('hidden');
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') panel.classList.add('hidden');
            });
        });
    }

    document.addEventListener('DOMContentLoaded', initPickers);
    document.addEventListener('livewire:navigated', initPickers);
    document.addEventListener('livewire:initialized', initPickers);
    new MutationObserver(initPickers).observe(document.documentElement, { childList: true, subtree: true });
})();
</script>
@endonce
