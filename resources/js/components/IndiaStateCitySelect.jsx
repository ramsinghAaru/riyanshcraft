import React, { useEffect, useState } from 'react';
import { DEFAULT_COUNTRY, getCitiesForState, INDIA_STATES, normalizeIndianState } from '../data/indiaLocations';

const OTHER_CITY_VALUE = '__OTHER_CITY__';

/**
 * Reusable Indian State dropdown + dependent City selector (with India default).
 */
export default function IndiaStateCitySelect({
    stateValue = '',
    cityValue = '',
    onStateChange,
    onCityChange,
    onBothChange,
    required = false,
    showLabels = true,
    showCountryBadge = true,
    compact = false,
    inputClassName = '',
    containerClassName = '',
}) {
    const normalizedState = normalizeIndianState(stateValue);
    const knownCities = getCitiesForState(normalizedState);
    const hasExactKnownCity = knownCities.some((c) => c.toLowerCase() === String(cityValue || '').trim().toLowerCase());
    const [manualMode, setManualMode] = useState(
        Boolean(normalizedState && cityValue && !hasExactKnownCity)
    );

    useEffect(() => {
        if (!normalizedState) {
            setManualMode(false);
            return;
        }
        const trimmed = String(cityValue || '').trim();
        if (trimmed && !knownCities.some((c) => c.toLowerCase() === trimmed.toLowerCase())) {
            setManualMode(true);
        }
    }, [normalizedState, cityValue]);

    const fieldClass =
        inputClassName ||
        (compact
            ? 'w-full rounded-lg border border-[#E9DFD0] bg-white px-3 py-2 text-xs text-[#1B1C1C] focus:outline-none focus:border-[#263D32]'
            : 'w-full rounded border border-[#E9DFD0] bg-[#FCF9F8] px-4 py-2.5 text-sm text-[#1B1C1C] focus:outline-none focus:border-[#263D32]');

    const labelClass = compact
        ? 'block text-[11px] font-semibold text-[#5C4D40] mb-1'
        : 'block text-[11px] uppercase tracking-[0.08em] font-semibold text-[#424844] mb-1';

    const handleStatePick = (nextState) => {
        const nextCities = getCitiesForState(nextState);
        const currentTrimmed = String(cityValue || '').trim();
        const keepCity = nextCities.find((c) => c.toLowerCase() === currentTrimmed.toLowerCase()) || '';
        setManualMode(false);
        if (onBothChange) {
            onBothChange(nextState, keepCity);
        } else {
            onStateChange?.(nextState);
            if (!keepCity) onCityChange?.('');
        }
    };

    const handleCityPick = (val) => {
        if (val === OTHER_CITY_VALUE) {
            setManualMode(true);
            onCityChange?.('');
            return;
        }
        setManualMode(false);
        onCityChange?.(val);
    };

    const selectedCityOption = manualMode
        ? OTHER_CITY_VALUE
        : knownCities.find((c) => c.toLowerCase() === String(cityValue || '').trim().toLowerCase()) || '';

    return (
        <div className={containerClassName || 'grid grid-cols-1 sm:grid-cols-2 gap-3 sm:col-span-2'}>
            <div>
                {showLabels && (
                    <label className={labelClass}>
                        State {required ? '*' : ''} {showCountryBadge ? <span className="text-[10px] font-normal text-[#765438]">({DEFAULT_COUNTRY})</span> : null}
                    </label>
                )}
                <select
                    required={required}
                    value={normalizedState}
                    onChange={(e) => handleStatePick(e.target.value)}
                    className={fieldClass}
                    aria-label="Indian State"
                >
                    <option value="">
                        {showLabels ? `-- Select State (${DEFAULT_COUNTRY}) --` : `Select State (${DEFAULT_COUNTRY})${required ? ' *' : ''}`}
                    </option>
                    {normalizedState && !INDIA_STATES.includes(normalizedState) && (
                        <option value={normalizedState}>{normalizedState}</option>
                    )}
                    {INDIA_STATES.map((st) => (
                        <option key={st} value={st}>
                            {st}
                        </option>
                    ))}
                </select>
            </div>

            <div>
                {showLabels && (
                    <label className={labelClass}>
                        City {required ? '*' : ''}
                    </label>
                )}
                {!manualMode ? (
                    <select
                        required={required}
                        disabled={!normalizedState}
                        value={selectedCityOption}
                        onChange={(e) => handleCityPick(e.target.value)}
                        className={`${fieldClass} disabled:opacity-60`}
                        aria-label="City"
                    >
                        <option value="">
                            {!normalizedState
                                ? 'Select State First'
                                : showLabels
                                    ? `-- Select City in ${normalizedState} --`
                                    : `Select City in ${normalizedState}${required ? ' *' : ''}`}
                        </option>
                        {knownCities.map((c) => (
                            <option key={c} value={c}>
                                {c}
                            </option>
                        ))}
                        {normalizedState && <option value={OTHER_CITY_VALUE}>Other City (Enter Manually)</option>}
                    </select>
                ) : (
                    <div className="flex gap-1.5">
                        <input
                            required={required}
                            type="text"
                            placeholder={`Enter city in ${normalizedState || DEFAULT_COUNTRY}${required ? ' *' : ''}`}
                            value={cityValue}
                            onChange={(e) => onCityChange?.(e.target.value)}
                            className={fieldClass}
                        />
                        <button
                            type="button"
                            onClick={() => {
                                setManualMode(false);
                                onCityChange?.('');
                            }}
                            className="shrink-0 rounded border border-[#E9DFD0] bg-white px-2.5 text-[11px] font-semibold text-[#765438] hover:bg-[#FCF9F8]"
                            title="Back to City List"
                        >
                            List
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
