import React, { useEffect, useMemo, useRef, useState } from 'react';
import api from '../api/client';

/**
 * Reusable server-side DataTable supporting debounced search, allow-listed column sorting,
 * page-size switching, and Laravel LengthAwarePaginator navigation.
 */
export default function ServerDataTable({
    endpoint,
    columns = [],
    extraParams = {},
    searchPlaceholder = 'Search records...',
    refreshKey = 0,
    toolbarLeft = null,
    toolbarRight = null,
    bulkBar = null,
    selectable = false,
    selectedIds = [],
    onSelectionChange = null,
    emptyText = 'No matching records found.',
    defaultSort = 'id',
    defaultDir = 'desc',
    initialPerPage = 10,
    onDataLoaded = null,
}) {
    const [searchInput, setSearchInput] = useState('');
    const [debouncedQuery, setDebouncedQuery] = useState('');
    const [sortBy, setSortBy] = useState(defaultSort);
    const [sortDir, setSortDir] = useState(defaultDir);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(initialPerPage);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({
        current_page: 1,
        last_page: 1,
        per_page: initialPerPage,
        total: 0,
        from: 0,
        to: 0,
    });

    const requestSeq = useRef(0);
    const extraKey = useMemo(() => JSON.stringify(extraParams || {}), [extraParams]);

    // Debounce search query so rapid typing triggers a single server query.
    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedQuery(searchInput.trim());
            setPage(1);
        }, 250);
        return () => clearTimeout(timer);
    }, [searchInput]);

    // Reset to page 1 when external filters change.
    useEffect(() => {
        setPage(1);
    }, [extraKey, endpoint]);

    useEffect(() => {
        let cancelled = false;
        const seq = ++requestSeq.current;

        const fetchPage = async () => {
            setLoading(true);
            setError('');
            try {
                const parsedExtra = extraKey ? JSON.parse(extraKey) : {};
                const params = {
                    page,
                    per_page: perPage,
                    sort_by: sortBy,
                    sort_dir: sortDir,
                    ...parsedExtra,
                };
                if (debouncedQuery) {
                    params.q = debouncedQuery;
                }

                const res = await api.get(endpoint, { params });
                if (cancelled || seq !== requestSeq.current) return;

                const payload = res.data || {};
                const pageRows = Array.isArray(payload.data) ? payload.data : [];
                setRows(pageRows);
                const nextMeta = {
                    current_page: Number(payload.current_page || 1),
                    last_page: Math.max(1, Number(payload.last_page || 1)),
                    per_page: Number(payload.per_page || perPage),
                    total: Number(payload.total ?? pageRows.length),
                    from: Number(payload.from || 0),
                    to: Number(payload.to || 0),
                };
                setMeta(nextMeta);
                if (typeof onDataLoaded === 'function') {
                    onDataLoaded(payload);
                }
            } catch (err) {
                if (!cancelled && seq === requestSeq.current) {
                    setError(err?.response?.data?.message || 'Unable to load table records.');
                }
            } finally {
                if (!cancelled && seq === requestSeq.current) {
                    setLoading(false);
                }
            }
        };

        fetchPage();
        return () => {
            cancelled = true;
        };
    }, [endpoint, page, perPage, sortBy, sortDir, debouncedQuery, extraKey, refreshKey]);

    const handleSort = (column) => {
        if (!column?.sortKey) return;
        if (sortBy === column.sortKey) {
            setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
        } else {
            setSortBy(column.sortKey);
            setSortDir('asc');
        }
        setPage(1);
    };

    const pageNumbers = useMemo(() => {
        const totalPages = meta.last_page || 1;
        const current = meta.current_page || 1;
        const start = Math.max(1, current - 2);
        const end = Math.min(totalPages, current + 2);
        const list = [];
        for (let p = start; p <= end; p++) list.push(p);
        return list;
    }, [meta.current_page, meta.last_page]);

    const visibleRowIds = useMemo(() => rows.map((r) => r.id).filter((id) => id !== undefined && id !== null), [rows]);
    const allVisibleSelected = selectable && visibleRowIds.length > 0 && visibleRowIds.every((id) => selectedIds.includes(id));

    const toggleSelectAllVisible = () => {
        if (!selectable || typeof onSelectionChange !== 'function') return;
        if (allVisibleSelected) {
            onSelectionChange(selectedIds.filter((id) => !visibleRowIds.includes(id)));
        } else {
            const merged = new Set([...selectedIds, ...visibleRowIds]);
            onSelectionChange(Array.from(merged));
        }
    };

    const toggleRowSelection = (rowId) => {
        if (!selectable || typeof onSelectionChange !== 'function') return;
        if (selectedIds.includes(rowId)) {
            onSelectionChange(selectedIds.filter((id) => id !== rowId));
        } else {
            onSelectionChange([...selectedIds, rowId]);
        }
    };

    const totalColSpan = columns.length + (selectable ? 1 : 0);

    return (
        <div className="bg-white rounded-lg border border-[#E9DFD0] shadow-xs overflow-hidden">
            {/* Top Toolbar */}
            <div className="p-3 sm:p-4 border-b border-[#E9DFD0] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 bg-[#FCF9F8]">
                <div className="flex flex-wrap items-center gap-2.5">
                    <div className="relative w-full sm:w-64 md:w-72">
                        <input
                            type="search"
                            value={searchInput}
                            onChange={(e) => setSearchInput(e.target.value)}
                            placeholder={searchPlaceholder}
                            className="w-full rounded border border-[#E9DFD0] bg-white pl-3.5 pr-8 py-2 text-xs sm:text-sm text-[#1B1C1C] placeholder:text-[#727974] focus:outline-none focus:border-[#263D32]"
                        />
                        {searchInput && (
                            <button
                                type="button"
                                onClick={() => setSearchInput('')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#727974] hover:text-[#1B1C1C] text-xs"
                                aria-label="Clear search"
                            >
                                ×
                            </button>
                        )}
                    </div>
                    {toolbarLeft}
                </div>

                <div className="flex flex-wrap items-center justify-between sm:justify-end gap-2.5">
                    {toolbarRight}
                    <label className="inline-flex items-center gap-1.5 text-xs text-[#424844]">
                        <span>Rows</span>
                        <select
                            value={perPage}
                            onChange={(e) => {
                                setPerPage(Number(e.target.value));
                                setPage(1);
                            }}
                            className="rounded border border-[#E9DFD0] bg-white px-2 py-1.5 text-xs font-medium text-[#1B1C1C] focus:outline-none focus:border-[#263D32]"
                        >
                            <option value={10}>10</option>
                            <option value={20}>20</option>
                            <option value={50}>50</option>
                        </select>
                    </label>
                </div>
            </div>

            {selectable && selectedIds.length > 0 && bulkBar && (
                <div className="px-3 sm:px-4 py-2.5 bg-[#F4ECE1] border-b border-[#E9DFD0] flex flex-wrap items-center justify-between gap-2.5">
                    {bulkBar}
                </div>
            )}

            {error && (
                <div className="px-4 py-2.5 bg-[#FFDAD6]/40 border-b border-[#BA1A1A]/20 text-xs text-[#93000A]">
                    {error}
                </div>
            )}

            {/* Table */}
            <div className="overflow-x-auto">
                <table className="w-full text-sm text-left border-collapse">
                    <thead className="bg-[#E9DFD0]/50 border-b border-[#E9DFD0] text-[11px] uppercase tracking-[0.08em] text-[#424844]">
                        <tr>
                            {selectable && (
                                <th className="w-10 px-3 py-3 text-center">
                                    <input
                                        type="checkbox"
                                        checked={allVisibleSelected}
                                        onChange={toggleSelectAllVisible}
                                        aria-label="Select all visible rows"
                                        className="h-4 w-4 rounded border-[#B7A693] text-[#263D32] accent-[#263D32] cursor-pointer"
                                    />
                                </th>
                            )}
                            {columns.map((col, idx) => {
                                const isSorted = col.sortKey && sortBy === col.sortKey;
                                return (
                                    <th
                                        key={col.key || idx}
                                        className={`px-4 py-3 font-semibold whitespace-nowrap ${col.headerClassName || ''}`}
                                    >
                                        {col.sortKey ? (
                                            <button
                                                type="button"
                                                onClick={() => handleSort(col)}
                                                className="inline-flex items-center gap-1 hover:text-[#10271D] transition-colors cursor-pointer"
                                            >
                                                <span>{col.label}</span>
                                                <span className={`text-[10px] ${isSorted ? 'text-[#10271D] font-bold' : 'text-[#727974]/60'}`}>
                                                    {isSorted ? (sortDir === 'asc' ? '▲' : '▼') : '⇅'}
                                                </span>
                                            </button>
                                        ) : (
                                            col.label
                                        )}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[#F0EDED]">
                        {loading && rows.length === 0 ? (
                            <tr>
                                <td colSpan={totalColSpan} className="px-4 py-10 text-center text-xs text-[#424844]">
                                    Loading table data...
                                </td>
                            </tr>
                        ) : rows.length === 0 ? (
                            <tr>
                                <td colSpan={totalColSpan} className="px-4 py-10 text-center text-xs text-[#424844]">
                                    {emptyText}
                                </td>
                            </tr>
                        ) : (
                            rows.map((row, rowIndex) => {
                                const isSelected = selectable && selectedIds.includes(row.id);
                                return (
                                    <tr
                                        key={row.id || rowIndex}
                                        className={`hover:bg-[#F8F5EF] transition-colors ${isSelected ? 'bg-[#F4ECE1]/60' : ''} ${loading ? 'opacity-60' : ''}`}
                                    >
                                        {selectable && (
                                            <td className="w-10 px-3 py-3.5 text-center align-middle">
                                                <input
                                                    type="checkbox"
                                                    checked={isSelected}
                                                    onChange={() => toggleRowSelection(row.id)}
                                                    aria-label={`Select row ${row.id}`}
                                                    className="h-4 w-4 rounded border-[#B7A693] text-[#263D32] accent-[#263D32] cursor-pointer"
                                                />
                                            </td>
                                        )}
                                        {columns.map((col, colIndex) => (
                                            <td
                                                key={col.key || colIndex}
                                                className={`px-4 py-3.5 align-middle ${col.cellClassName || ''}`}
                                            >
                                                {col.render ? col.render(row) : row?.[col.key] ?? '—'}
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>

            {/* Pagination Footer */}
            <div className="px-4 py-3 border-t border-[#E9DFD0] bg-[#FCF9F8] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-[#424844]">
                <div>
                    {meta.total > 0 ? (
                        <span>
                            Showing <strong className="text-[#1B1C1C]">{meta.from}</strong>–
                            <strong className="text-[#1B1C1C]">{meta.to}</strong> of{' '}
                            <strong className="text-[#1B1C1C]">{meta.total}</strong> records
                        </span>
                    ) : (
                        <span>0 records</span>
                    )}
                </div>
                <div className="flex items-center gap-1 flex-wrap">
                    <button
                        type="button"
                        disabled={meta.current_page <= 1 || loading}
                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                        className="px-2.5 py-1 rounded border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:bg-[#F8F5EF] disabled:opacity-40"
                    >
                        Prev
                    </button>
                    {pageNumbers.map((p) => (
                        <button
                            key={p}
                            type="button"
                            disabled={loading}
                            onClick={() => setPage(p)}
                            className={`px-2.5 py-1 rounded border text-xs font-semibold ${
                                p === meta.current_page
                                    ? 'border-[#10271D] bg-[#10271D] text-white'
                                    : 'border-[#E9DFD0] bg-white text-[#1B1C1C] hover:bg-[#F8F5EF]'
                            }`}
                        >
                            {p}
                        </button>
                    ))}
                    <button
                        type="button"
                        disabled={meta.current_page >= meta.last_page || loading}
                        onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                        className="px-2.5 py-1 rounded border border-[#E9DFD0] bg-white text-[#1B1C1C] hover:bg-[#F8F5EF] disabled:opacity-40"
                    >
                        Next
                    </button>
                </div>
            </div>
        </div>
    );
}
