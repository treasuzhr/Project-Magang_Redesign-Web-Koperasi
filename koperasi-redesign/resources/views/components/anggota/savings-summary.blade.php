@props(['label', 'value', 'note' => null])

@once
    <style>
        .member-savings-summary {
            display: grid;
            min-width: 0;
            min-height: 60px;
            grid-template-columns: minmax(0, 1fr);
            align-items: center;
            gap: 2px 12px;
            padding: 12px 20px;
            border-radius: 24px;
            background: #fff;
            box-shadow: 0 14px 28px rgba(21, 36, 28, .06);
        }

        .member-savings-summary__content {
            display: flex;
            min-width: 0;
            align-items: baseline;
            flex-wrap: wrap;
            gap: 2px 12px;
        }

        .member-savings-summary__label {
            color: #52635a;
            font-size: .875rem;
            font-weight: 600;
            line-height: 1.2;
        }

        .member-savings-summary__value {
            min-width: 0;
            color: #15241c;
            font-family: 'Bricolage Grotesque', sans-serif;
            font-size: clamp(1.375rem, 1.65vw, 1.5rem);
            font-variant-numeric: tabular-nums;
            font-weight: 700;
            letter-spacing: -.035em;
            line-height: 1.1;
            overflow-wrap: anywhere;
        }

        .member-savings-summary__note {
            margin: 0;
            color: #52635a;
            font-size: .72rem;
            line-height: 1.2;
        }

        @media (min-width: 641px) {
            .member-savings-summary {
                grid-template-columns: minmax(0, 1fr) auto;
            }

            .member-savings-summary__note {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 640px) {
            .member-savings-summary {
                min-height: 56px;
                padding: 12px 16px;
                border-radius: 18px;
            }

            .member-savings-summary__content {
                gap: 3px 8px;
            }

        }

        @media (prefers-reduced-motion: no-preference) {
            html.js body.page-public .member-portal .member-savings-summary[data-reveal] {
                opacity: 0;
                translate: none;
                scale: 1;
                transform: translateY(12px);
                transition: opacity 550ms ease, transform 550ms ease;
            }

            html.js body.page-public .member-portal .member-savings-summary[data-reveal].is-in {
                opacity: 1;
                transform: none;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .member-savings-summary[data-reveal] {
                opacity: 1;
                translate: none;
                scale: 1;
                transform: none;
                transition: none;
            }
        }
    </style>
@endonce

<section {{ $attributes->class(['member-savings-summary']) }} data-reveal aria-label="Ringkasan simpanan">
    <div class="member-savings-summary__content">
        <span class="member-savings-summary__label">{{ $label }}</span>
        <strong class="member-savings-summary__value">{{ $value < 0 ? '-Rp ' : 'Rp ' }}<span @if ($value >= 0) data-count-up="{{ $value }}" @endif>{{ number_format(abs($value), 0, ',', '.') }}</span></strong>
    </div>
    @if ($note !== null)
        <p class="member-savings-summary__note">{{ $note }}</p>
    @endif
</section>
