import React, { useState } from 'react';

export const ADDRESS_LINE_LIMIT = 100;

/**
 * Splits a long Address Line 1 (> limit chars) cleanly at word/comma boundary
 * into address_line_1 (<= limit) and address_line_2 (<= limit).
 */
export function splitLongAddressLines(rawLine1 = '', rawLine2 = '', limit = ADDRESS_LINE_LIMIT) {
    const clean1 = String(rawLine1 || '').replace(/\s+/g, ' ').trimStart();
    const clean2 = String(rawLine2 || '');

    if (clean1.length <= limit) {
        return {
            address_line_1: clean1,
            address_line_2: clean2.slice(0, limit),
            wasSplit: false,
        };
    }

    const head = clean1.slice(0, limit);
    const commaIdx = head.lastIndexOf(',');
    const spaceIdx = head.lastIndexOf(' ');
    const splitAt = commaIdx >= 35 ? commaIdx : spaceIdx >= 35 ? spaceIdx : limit;

    const part1 = clean1.slice(0, splitAt).replace(/[,\s]+$/g, '');
    const overflow = clean1.slice(splitAt).replace(/^[,\s]+/g, '');
    const merged2 = [overflow, clean2.trim()].filter(Boolean).join(', ').slice(0, limit);

    return {
        address_line_1: part1.slice(0, limit),
        address_line_2: merged2,
        wasSplit: true,
    };
}

export default function AddressLinesInput({
    line1Value = '',
    line2Value = '',
    onChange,
    required = true,
    limit = ADDRESS_LINE_LIMIT,
    inputClassName = 'w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-3 py-2 text-sm',
    containerClassName = 'sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3',
    showLabels = false,
}) {
    const [splitNotice, setSplitNotice] = useState(false);

    const handleLine1Change = (e) => {
        const val = e.target.value;
        if (val.length > limit) {
            const next = splitLongAddressLines(val, line2Value, limit);
            setSplitNotice(next.wasSplit);
            onChange({
                address_line_1: next.address_line_1,
                address_line_2: next.address_line_2,
            });
            return;
        }
        setSplitNotice(false);
        onChange({
            address_line_1: val,
            address_line_2: String(line2Value || '').slice(0, limit),
        });
    };

    const handleLine2Change = (e) => {
        setSplitNotice(false);
        onChange({
            address_line_1: String(line1Value || '').slice(0, limit),
            address_line_2: e.target.value.slice(0, limit),
        });
    };

    return (
        <div className={containerClassName}>
            <div>
                {showLabels && (
                    <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">
                        Address Line 1 {required ? '*' : '(Optional)'}
                    </label>
                )}
                <input
                    required={required}
                    maxLength={limit * 2}
                    placeholder={required ? `Address Line 1: House / Flat / Street * (max ${limit})` : `Address Line 1 (max ${limit})`}
                    value={line1Value}
                    onChange={handleLine1Change}
                    className={inputClassName}
                />
                <div className="mt-1 flex items-center justify-between text-[10px] text-[#6B5B4D]">
                    <span>{splitNotice ? 'Long address split cleanly into Line 2' : `Courier limit: ${limit} chars`}</span>
                    <span className={String(line1Value || '').length >= limit ? 'font-bold text-amber-700' : ''}>
                        {String(line1Value || '').length}/{limit}
                    </span>
                </div>
            </div>
            <div>
                {showLabels && (
                    <label className="block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1">
                        Address Line 2 (Landmark / Area)
                    </label>
                )}
                <input
                    maxLength={limit}
                    placeholder={`Address Line 2: Area / Landmark (max ${limit})`}
                    value={line2Value}
                    onChange={handleLine2Change}
                    className={inputClassName}
                />
                <div className="mt-1 flex items-center justify-between text-[10px] text-[#6B5B4D]">
                    <span>Auto-receives overflow if Line 1 exceeds {limit} chars</span>
                    <span className={String(line2Value || '').length >= limit ? 'font-bold text-amber-700' : ''}>
                        {String(line2Value || '').length}/{limit}
                    </span>
                </div>
            </div>
        </div>
    );
}
