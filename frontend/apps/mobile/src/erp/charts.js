import React, { useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { useTheme } from '../theme.js';
import { formatNumber, rupees } from './data.js';

/** Mobile versions of the web ERP charts (web/src/pages/erp/ErpCharts.jsx), drawn with plain views. */
export const PALETTE = ['#2563eb', '#f59e0b', '#10b981', '#8b5cf6', '#ef4444', '#06b6d4', '#64748b'];

const AXIS = 36;
const PLOT = 112;
const TOP = 22;
const TICKS = [0, 0.25, 0.5, 0.75, 1];

/** Chart labels are written like the web: ₹12.5K, without the space. */
const money = (value) => rupees(value).replace(' ', '');

export const niceMax = (max) => {
    if (max <= 0) return 1;
    const power = 10 ** Math.floor(Math.log10(max));
    return [1, 2, 5, 10].find((factor) => factor * power >= max) * power;
};

function Empty({ height = TOP + PLOT }) {
    const { colors } = useTheme();
    return <View style={{ height, borderRadius: 12, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.border, alignItems: 'center', justifyContent: 'center' }}>
        <Text style={{ color: colors.muted, fontSize: 14 }}>No data yet</Text>
    </View>;
}

/** Dark value bubble above a tapped point, kept inside the chart. `label` may hold several lines. */
function Tooltip({ x, y, width, label, size = 60 }) {
    const lines = String(label).split('\n').length;
    return <View pointerEvents="none" style={{ position: 'absolute', zIndex: 2, left: Math.max(Math.min(x - size / 2, width - size), 0), top: Math.max(y - 12 - lines * 14, 0), width: size, paddingVertical: 3, paddingHorizontal: 4, borderRadius: 5, backgroundColor: '#0f172a' }}>
        <Text style={{ color: '#fff', fontSize: 10, lineHeight: 14, textAlign: 'center' }}>{label}</Text>
    </View>;
}

/** Grid lines, y labels and x labels around a plot area whose width is measured on layout. */
function Frame({ max, format, labels, edgeLabels, children }) {
    const { colors } = useTheme();
    const [width, setWidth] = useState(0);
    const plotWidth = Math.max(width - AXIS, 0);
    const slot = labels.length ? plotWidth / labels.length : 0;

    return <View onLayout={(event) => setWidth(event.nativeEvent.layout.width)} style={{ height: TOP + PLOT + 18 }}>
        {TICKS.map((tick) => <View key={tick} style={{ position: 'absolute', left: 0, right: 0, top: TOP + PLOT - tick * PLOT - 6, height: 12, flexDirection: 'row', alignItems: 'center' }}>
            <Text style={{ width: AXIS - 4, color: colors.muted, fontSize: 8, textAlign: 'right' }} numberOfLines={1}>{format(max * tick)}</Text>
            <View style={{ flex: 1, marginLeft: 4, height: 1, backgroundColor: colors.border, opacity: 0.6 }} />
        </View>)}
        {width ? <View style={{ position: 'absolute', left: AXIS, top: 0, width: plotWidth, height: TOP + PLOT }}>{children(plotWidth)}</View> : null}
        {width ? labels.map((label, index) => {
            const x = edgeLabels ? edgeLabels(plotWidth, index) : slot * index + slot / 2;
            const size = edgeLabels ? plotWidth / labels.length : slot;
            return <Text key={label} numberOfLines={1} style={{ position: 'absolute', top: TOP + PLOT + 5, left: Math.min(Math.max(AXIS + x - size / 2, 0), width - size), width: size, textAlign: 'center', color: colors.muted, fontSize: 8 }}>{label}</Text>;
        }) : null}
    </View>;
}

export function AreaChart({ data, format = money, color = PALETTE[0] }) {
    const { colors } = useTheme();
    const [active, setActive] = useState(null);
    if (!data?.length || data.every((row) => !row.value)) return <Empty />;

    const max = niceMax(Math.max(...data.map((row) => row.value)));
    const inset = 8;
    const pointX = (width, index) => (data.length === 1 ? width / 2 : inset + (index / (data.length - 1)) * (width - inset * 2));
    const pointY = (value) => TOP + PLOT - (value / max) * PLOT;

    return <Frame max={max} format={format} labels={data.map((row) => row.label)} edgeLabels={pointX}>{(width) => {
        const points = data.map((row, index) => [pointX(width, index), pointY(row.value)]);
        const fill = [];
        points.slice(1).forEach(([x2, y2], index) => {
            const [x1, y1] = points[index];
            for (let x = Math.ceil(x1); x < x2; x += 2) {
                const y = y1 + ((x - x1) / (x2 - x1)) * (y2 - y1);
                fill.push(<View key={x} style={{ position: 'absolute', left: x, top: y, width: 2, height: TOP + PLOT - y, backgroundColor: color, opacity: 0.12 }} />);
            }
        });

        return <>
            {fill}
            {points.slice(1).map(([x2, y2], index) => {
                const [x1, y1] = points[index];
                const length = Math.hypot(x2 - x1, y2 - y1);
                return <View key={index} style={{ position: 'absolute', left: (x1 + x2 - length) / 2, top: (y1 + y2) / 2 - 1, width: length, height: 2, borderRadius: 1, backgroundColor: color, transform: [{ rotate: `${Math.atan2(y2 - y1, x2 - x1)}rad` }] }} />;
            })}
            {points.map(([x, y], index) => <View key={data[index].label} pointerEvents="none" style={{ position: 'absolute', left: x - 4, top: y - 4, width: 8, height: 8, borderRadius: 4, borderWidth: 2, borderColor: color, backgroundColor: active === index ? color : colors.surface }} />)}
            {points.map(([x], index) => <Pressable key={data[index].label} accessibilityLabel={`${data[index].label}: ${format(data[index].value)}`} onPress={() => setActive(active === index ? null : index)} style={{ position: 'absolute', left: x - width / data.length / 2, top: 0, width: width / data.length, height: TOP + PLOT }} />)}
            {active !== null && points[active] ? <Tooltip x={points[active][0]} y={points[active][1]} width={width} label={format(data[active].value)} /> : null}
        </>;
    }}</Frame>;
}

export function BarChart({ data, format = money, color = PALETTE[0] }) {
    const [active, setActive] = useState(null);
    if (!data?.length || data.every((row) => !row.value)) return <Empty />;
    const max = niceMax(Math.max(...data.map((row) => row.value)));

    return <Frame max={max} format={format} labels={data.map((row) => row.label)}>{(width) => {
        const slot = width / data.length;
        const bar = Math.min(28, slot * 0.4);
        return <>
            {data.map((row, index) => {
                const height = Math.max((row.value / max) * PLOT, 0);
                return <Pressable key={row.label} accessibilityLabel={`${row.label}: ${format(row.value)}`} onPress={() => setActive(active === index ? null : index)} style={{ position: 'absolute', left: slot * index, bottom: 0, width: slot, height: PLOT, justifyContent: 'flex-end', alignItems: 'center' }}>
                    <View style={{ width: bar, height, borderTopLeftRadius: 3, borderTopRightRadius: 3, backgroundColor: color, opacity: active === null || active === index ? 1 : 0.45 }} />
                </Pressable>;
            })}
            {active !== null && data[active] ? <Tooltip x={slot * active + slot / 2} y={TOP + PLOT - (data[active].value / max) * PLOT} width={width} label={format(data[active].value)} /> : null}
        </>;
    }}</Frame>;
}

export function Legend({ items }) {
    const { colors } = useTheme();
    return <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 14, marginTop: 8 }}>{items.map((item) => <View key={item.label} style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
        <View style={{ width: 9, height: 9, borderRadius: 3, backgroundColor: item.color }} />
        <Text style={{ color: colors.textSecondary, fontSize: 12 }}>{item.label}</Text>
    </View>)}</View>;
}

export function GroupedBarChart({ categories, series }) {
    const [active, setActive] = useState(null);
    if (!categories?.length || !series?.length) return <Empty />;
    const max = niceMax(Math.max(1, ...series.flatMap((item) => Object.values(item.values))));
    const format = (value) => formatNumber(value, 0);
    const summary = (category) => [category, ...series.map((item) => `${item.name}: ${formatNumber(item.values[category] ?? 0, 1)} kg`)].join('\n');

    return <View>
        <Frame max={max} format={format} labels={categories}>{(width) => {
            const slot = width / categories.length;
            const bar = Math.min(10, (slot * 0.8) / series.length);
            const selected = categories[active];
            return <>
                {categories.map((category, ci) => <Pressable key={category} accessibilityLabel={summary(category)} onPress={() => setActive(active === ci ? null : ci)} style={{ position: 'absolute', left: slot * ci, bottom: 0, width: slot, height: PLOT, flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'center', gap: 1, opacity: selected === undefined || active === ci ? 1 : 0.45 }}>
                    {series.map((item, si) => <View key={item.name} style={{ width: Math.max(bar - 1, 2), height: ((item.values[category] ?? 0) / max) * PLOT, borderTopLeftRadius: 2, borderTopRightRadius: 2, backgroundColor: PALETTE[si % PALETTE.length] }} />)}
                </Pressable>)}
                {selected !== undefined ? <Tooltip size={130} x={slot * active + slot / 2} y={TOP + PLOT - (Math.max(...series.map((item) => item.values[selected] ?? 0)) / max) * PLOT} width={width} label={summary(selected)} /> : null}
            </>;
        }}</Frame>
        <Legend items={series.map((item, index) => ({ label: item.name, color: PALETTE[index % PALETTE.length] }))} />
    </View>;
}

const DONUT = 140;
const RING = 18;
const STEPS = 180;

export function DonutChart({ data, centerLabel = 'Total' }) {
    const { colors } = useTheme();
    const [active, setActive] = useState(null);
    if (!data?.length || data.every((row) => !row.value)) return <Empty height={DONUT} />;

    const total = data.reduce((sum, row) => sum + row.value, 0);
    const radius = (DONUT - RING) / 2;
    const step = (2 * Math.PI * radius) / STEPS + 1;
    const rowAt = (share) => {
        let sum = 0;
        return Math.max(data.findIndex((row) => (sum += row.value) / total > share), 0);
    };
    const toggle = (index) => setActive(active === index ? null : index);
    const summary = (row) => `${row.label}: ${row.value} (${formatNumber((row.value / total) * 100, 1)}%)`;

    return <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 20 }}>
        <View style={{ width: DONUT, height: DONUT }}>
            {Array.from({ length: STEPS }, (_, index) => {
                const angle = (index / STEPS) * 2 * Math.PI - Math.PI / 2;
                const row = rowAt((index + 0.5) / STEPS);
                return <Pressable key={index} onPress={() => toggle(row)} style={{ position: 'absolute', width: RING, height: step, left: DONUT / 2 + radius * Math.cos(angle) - RING / 2, top: DONUT / 2 + radius * Math.sin(angle) - step / 2, backgroundColor: PALETTE[row % PALETTE.length], opacity: !data[active] || active === row ? 1 : 0.4, transform: [{ rotate: `${angle}rad` }] }} />;
            })}
            <View pointerEvents="none" style={{ position: 'absolute', left: 0, right: 0, top: 0, bottom: 0, alignItems: 'center', justifyContent: 'center' }}>
                <Text style={{ color: colors.text, fontSize: 22, fontWeight: '800' }}>{total}</Text>
                <Text style={{ color: colors.muted, fontSize: 11 }}>{centerLabel}</Text>
            </View>
            {data[active] ? <Tooltip size={DONUT} x={DONUT / 2} y={46} width={DONUT} label={summary(data[active])} /> : null}
        </View>
        <View style={{ gap: 6 }}>{data.map((row, index) => <Pressable key={row.label} accessibilityLabel={summary(row)} onPress={() => toggle(index)} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: PALETTE[index % PALETTE.length] }} />
            <Text style={{ color: colors.textSecondary, fontSize: 14, textTransform: 'capitalize' }}>{row.label}</Text>
            <Text style={{ color: colors.text, fontSize: 14, fontWeight: '700' }}>{row.value}</Text>
        </Pressable>)}</View>
    </View>;
}

export function HorizontalBars({ data, format, color = PALETTE[2] }) {
    const { colors } = useTheme();
    const [active, setActive] = useState(null);
    const [width, setWidth] = useState(0);
    if (!data?.length || data.every((row) => !row.value)) return <Empty height={90} />;
    const max = Math.max(...data.map((row) => row.value));
    const total = data.reduce((sum, row) => sum + row.value, 0);

    return <View onLayout={(event) => setWidth(event.nativeEvent.layout.width)} style={{ gap: 12 }}>{data.map((row, index) => {
        const share = Math.max(2, (row.value / max) * 100);
        const summary = `${row.label}\n${format(row.value)} (${formatNumber((row.value / total) * 100, 1)}%)`;
        return <Pressable key={row.label} accessibilityLabel={summary} onPress={() => setActive(active === index ? null : index)} style={{ gap: 5, zIndex: active === index ? 1 : 0 }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8 }}>
                <Text style={{ flex: 1, color: colors.textSecondary, fontSize: 12, fontWeight: '600' }}>{row.label}</Text>
                <Text style={{ color: colors.text, fontSize: 12, fontWeight: '700' }}>{format(row.value)}</Text>
            </View>
            <View style={{ height: 9, borderRadius: 5, backgroundColor: colors.surfaceMuted }}><View style={{ height: 9, borderRadius: 5, width: `${share}%`, backgroundColor: color }} /></View>
            {active === index ? <Tooltip size={140} x={(share / 100) * width} y={30} width={width} label={summary} /> : null}
        </Pressable>;
    })}</View>;
}
