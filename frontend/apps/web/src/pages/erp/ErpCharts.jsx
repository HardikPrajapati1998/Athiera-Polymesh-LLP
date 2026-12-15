import React, { useState } from 'react';

const PALETTE = ['#2563eb', '#f59e0b', '#10b981', '#8b5cf6', '#ef4444', '#06b6d4', '#64748b'];
const compact = (value) => Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 1 }).format(value ?? 0);
const niceMax = (max) => { if (max <= 0) return 1; const power = 10 ** Math.floor(Math.log10(max)); const step = [1, 2, 5, 10].find((factor) => factor * power >= max); return step * power; };

function Empty({ height = 180 }) {
    return <div style={{ height }} className="grid place-items-center rounded-xl border border-dashed border-slate-200 text-sm text-slate-400">No data yet</div>;
}

/** Vertical bars for one series, or grouped by stage when `series` is given. */
export function BarChart({ data, format = compact, height = 220, color = PALETTE[0] }) {
    const [hover, setHover] = useState(null);
    if (!data?.length || data.every((row) => !row.value)) return <Empty height={height} />;
    const width = 560; const pad = { top: 16, right: 8, bottom: 28, left: 44 };
    const max = niceMax(Math.max(...data.map((row) => row.value)));
    const innerW = width - pad.left - pad.right; const innerH = height - pad.top - pad.bottom;
    const slot = innerW / data.length; const bar = Math.min(48, slot * 0.6);

    return <svg viewBox={`0 0 ${width} ${height}`} className="w-full" role="img" aria-label="Bar chart">
        {[0, 0.25, 0.5, 0.75, 1].map((tick) => { const y = pad.top + innerH - tick * innerH; return <g key={tick}><line x1={pad.left} x2={width - pad.right} y1={y} y2={y} stroke="#e2e8f0" strokeDasharray={tick ? '3 3' : undefined} /><text x={pad.left - 6} y={y + 3} textAnchor="end" fontSize="10" fill="#94a3b8">{format(max * tick)}</text></g>; })}
        {data.map((row, index) => { const h = (row.value / max) * innerH; const x = pad.left + index * slot + (slot - bar) / 2; const y = pad.top + innerH - h;
            return <g key={row.label} onMouseEnter={() => setHover(index)} onMouseLeave={() => setHover(null)}>
                <rect x={x} y={y} width={bar} height={Math.max(h, 0)} rx="4" fill={color} opacity={hover === null || hover === index ? 1 : 0.45} />
                <text x={x + bar / 2} y={height - 10} textAnchor="middle" fontSize="10" fill="#64748b">{row.label}</text>
                {hover === index && <g><rect x={x + bar / 2 - 36} y={y - 24} width="72" height="20" rx="5" fill="#0f172a" /><text x={x + bar / 2} y={y - 10} textAnchor="middle" fontSize="11" fill="#fff">{format(row.value)}</text></g>}
            </g>; })}
    </svg>;
}

/** Smooth area/line chart for a time series. */
export function AreaChart({ data, format = compact, height = 220, color = PALETTE[0] }) {
    const [hover, setHover] = useState(null);
    if (!data?.length || data.every((row) => !row.value)) return <Empty height={height} />;
    const width = 560; const pad = { top: 16, right: 12, bottom: 28, left: 48 };
    const max = niceMax(Math.max(...data.map((row) => row.value)));
    const innerW = width - pad.left - pad.right; const innerH = height - pad.top - pad.bottom;
    const point = (row, index) => [pad.left + (data.length === 1 ? innerW / 2 : (index / (data.length - 1)) * innerW), pad.top + innerH - (row.value / max) * innerH];
    const points = data.map(point);
    const line = points.map(([x, y], index) => `${index ? 'L' : 'M'}${x},${y}`).join(' ');
    const area = `${line} L${points.at(-1)[0]},${pad.top + innerH} L${points[0][0]},${pad.top + innerH} Z`;
    const gradient = `area-${color.replace('#', '')}`;

    return <svg viewBox={`0 0 ${width} ${height}`} className="w-full" role="img" aria-label="Trend chart">
        <defs><linearGradient id={gradient} x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stopColor={color} stopOpacity="0.28" /><stop offset="100%" stopColor={color} stopOpacity="0" /></linearGradient></defs>
        {[0, 0.25, 0.5, 0.75, 1].map((tick) => { const y = pad.top + innerH - tick * innerH; return <g key={tick}><line x1={pad.left} x2={width - pad.right} y1={y} y2={y} stroke="#e2e8f0" strokeDasharray={tick ? '3 3' : undefined} /><text x={pad.left - 6} y={y + 3} textAnchor="end" fontSize="10" fill="#94a3b8">{format(max * tick)}</text></g>; })}
        <path d={area} fill={`url(#${gradient})`} /><path d={line} fill="none" stroke={color} strokeWidth="2.5" strokeLinejoin="round" strokeLinecap="round" />
        {data.map((row, index) => <g key={row.label} onMouseEnter={() => setHover(index)} onMouseLeave={() => setHover(null)}>
            <rect x={points[index][0] - 24} y={pad.top} width="48" height={innerH} fill="transparent" />
            <circle cx={points[index][0]} cy={points[index][1]} r={hover === index ? 5 : 3.5} fill="#fff" stroke={color} strokeWidth="2" />
            <text x={points[index][0]} y={height - 10} textAnchor="middle" fontSize="10" fill="#64748b">{row.label}</text>
            {hover === index && <g><rect x={points[index][0] - 40} y={points[index][1] - 30} width="80" height="20" rx="5" fill="#0f172a" /><text x={points[index][0]} y={points[index][1] - 16} textAnchor="middle" fontSize="11" fill="#fff">{format(row.value)}</text></g>}
        </g>)}
    </svg>;
}

/** Multi-series grouped columns: `categories` on x, `series` = [{ name, values: {category: n} }]. */
export function GroupedBarChart({ categories, series, format = compact, height = 240 }) {
    if (!categories?.length || !series?.length) return <Empty height={height} />;
    const width = 560; const pad = { top: 16, right: 8, bottom: 28, left: 44 };
    const max = niceMax(Math.max(1, ...series.flatMap((item) => Object.values(item.values))));
    const innerW = width - pad.left - pad.right; const innerH = height - pad.top - pad.bottom;
    const slot = innerW / categories.length; const bar = Math.min(18, (slot * 0.8) / series.length);

    return <div><svg viewBox={`0 0 ${width} ${height}`} className="w-full" role="img" aria-label="Production chart">
        {[0, 0.25, 0.5, 0.75, 1].map((tick) => { const y = pad.top + innerH - tick * innerH; return <g key={tick}><line x1={pad.left} x2={width - pad.right} y1={y} y2={y} stroke="#e2e8f0" strokeDasharray={tick ? '3 3' : undefined} /><text x={pad.left - 6} y={y + 3} textAnchor="end" fontSize="10" fill="#94a3b8">{format(max * tick)}</text></g>; })}
        {categories.map((category, ci) => <g key={category}>
            {series.map((item, si) => { const value = item.values[category] ?? 0; const h = (value / max) * innerH; const x = pad.left + ci * slot + (slot - bar * series.length) / 2 + si * bar;
                return <rect key={item.name} x={x} y={pad.top + innerH - h} width={bar - 2} height={h} rx="3" fill={PALETTE[si % PALETTE.length]}><title>{`${item.name} — ${category}: ${value} kg`}</title></rect>; })}
            <text x={pad.left + ci * slot + slot / 2} y={height - 10} textAnchor="middle" fontSize="10" fill="#64748b">{category}</text>
        </g>)}
    </svg><Legend items={series.map((item, index) => ({ label: item.name, color: PALETTE[index % PALETTE.length] }))} /></div>;
}

export function Legend({ items }) {
    return <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">{items.map((item) => <span key={item.label} className="flex items-center gap-1.5"><span className="size-2.5 rounded-sm" style={{ background: item.color }} />{item.label}</span>)}</div>;
}

export function DonutChart({ data, size = 180, centerLabel = 'Total' }) {
    if (!data?.length || data.every((row) => !row.value)) return <Empty height={size} />;
    const total = data.reduce((sum, row) => sum + row.value, 0); const radius = size / 2 - 14; const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return <div className="flex flex-wrap items-center gap-6"><svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img" aria-label="Distribution chart">
        <g transform={`rotate(-90 ${size / 2} ${size / 2})`}>{data.map((row, index) => { const length = (row.value / total) * circumference; const circle = <circle key={row.label} cx={size / 2} cy={size / 2} r={radius} fill="none" stroke={PALETTE[index % PALETTE.length]} strokeWidth="22" strokeDasharray={`${length} ${circumference - length}`} strokeDashoffset={-offset}><title>{`${row.label}: ${row.value}`}</title></circle>; offset += length; return circle; })}</g>
        <text x="50%" y="48%" textAnchor="middle" fontSize="24" fontWeight="700" fill="#0f172a">{total}</text><text x="50%" y="60%" textAnchor="middle" fontSize="11" fill="#94a3b8">{centerLabel}</text>
    </svg><ul className="space-y-1.5 text-sm">{data.map((row, index) => <li key={row.label} className="flex items-center gap-2 capitalize"><span className="size-2.5 rounded-sm" style={{ background: PALETTE[index % PALETTE.length] }} /><span className="text-slate-600">{row.label}</span><span className="font-semibold text-slate-900">{row.value}</span></li>)}</ul></div>;
}

/** Horizontal bars, best for ranked labels (stock by store, ageing buckets). */
export function HorizontalBars({ data, format = compact, color = PALETTE[2] }) {
    if (!data?.length || data.every((row) => !row.value)) return <Empty height={140} />;
    const max = Math.max(...data.map((row) => row.value));

    return <ul className="space-y-3">{data.map((row) => <li key={row.label}><div className="mb-1 flex justify-between text-xs"><span className="font-medium text-slate-600">{row.label}</span><span className="font-semibold text-slate-900">{format(row.value)}</span></div>
        <div className="h-2.5 overflow-hidden rounded-full bg-slate-100"><div className="h-full rounded-full" style={{ width: `${Math.max(2, (row.value / max) * 100)}%`, background: color }} /></div></li>)}</ul>;
}
