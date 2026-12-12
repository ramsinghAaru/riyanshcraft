import React from 'react';
import PngIcon from './PngIcon';

/**
 * Standard e-commerce quantity stepper with - / + PNG icon buttons.
 */
export default function QuantityStepper({
    value = 1,
    min = 1,
    max = 999,
    disabled = false,
    onChange,
    compact = false,
}) {
    const qty = Math.max(min, Math.min(max, Number(value || min)));
    const canDec = !disabled && qty > min;
    const canInc = !disabled && qty < max;
    const iconSize = compact ? 18 : 22;

    return (
        <div
            className={`inline-flex items-center rounded-lg border border-[#D9CBB8] bg-[#FCF9F8] select-none ${
                compact ? 'h-9 px-1 gap-1' : 'h-11 px-1.5 gap-1.5'
            }`}
            role="group"
            aria-label="Quantity picker"
        >
            <button
                type="button"
                disabled={!canDec}
                onClick={() => canDec && onChange?.(qty - 1)}
                aria-label="Decrease quantity"
                className={`inline-flex items-center justify-center rounded-md transition ${
                    compact ? 'w-7 h-7' : 'w-8 h-8'
                } ${canDec ? 'hover:bg-[#E9DFD0]/70 cursor-pointer' : 'opacity-35 cursor-not-allowed'}`}
            >
                <PngIcon name="minus" size={iconSize} alt="-" />
            </button>

            <span
                className={`text-center font-bold text-[#1B1C1C] tabular-nums ${
                    compact ? 'min-w-[1.75rem] text-xs' : 'min-w-[2.25rem] text-sm'
                }`}
            >
                {qty}
            </span>

            <button
                type="button"
                disabled={!canInc}
                onClick={() => canInc && onChange?.(qty + 1)}
                aria-label="Increase quantity"
                className={`inline-flex items-center justify-center rounded-md transition ${
                    compact ? 'w-7 h-7' : 'w-8 h-8'
                } ${canInc ? 'hover:bg-[#E9DFD0]/70 cursor-pointer' : 'opacity-35 cursor-not-allowed'}`}
            >
                <PngIcon name="plus" size={iconSize} alt="+" />
            </button>
        </div>
    );
}
