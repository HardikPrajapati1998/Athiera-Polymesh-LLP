import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { Button, Card, Notice, SearchBox, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { KeyValues, Section, Stat } from '../hrms/kit.js';
import { ERP_API, clean, formatNumber, humanize, rupees, toQuery } from './data.js';
import { AreaChart, BarChart, DonutChart, GroupedBarChart, HorizontalBars } from './charts.js';
import { ErpField } from './fields.js';

const ROWS_SHOWN = 20;

const shortDate = (value) => new Date(`${value}T00:00:00`).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' });

/** Renders any API result: arrays of objects as cards, objects as key/value rows. */
export function DataView({ data }) {
    const { colors } = useTheme();
    const [limit, setLimit] = useState(ROWS_SHOWN);
    const text = (value) => <Text style={{ color: colors.text, fontSize: 14, fontWeight: '600', textAlign: 'right' }}>{value}</Text>;

    if (data === null || data === undefined || data === '') return text('—');
    if (typeof data === 'number') return text(formatNumber(data, 3));
    if (typeof data === 'boolean') return text(data ? 'Yes' : 'No');
    if (typeof data !== 'object') return text(String(data));

    if (Array.isArray(data)) {
        if (!data.length) return text('None');
        if (typeof data[0] !== 'object') return text(data.join(', '));
        return <View style={{ gap: 8, alignSelf: 'stretch' }}>
            {data.slice(0, limit).map((row, index) => <View key={index} style={{ borderWidth: 1, borderColor: colors.border, borderRadius: 12, padding: 10 }}><DataView data={row} /></View>)}
            {data.length > limit ? <Button small variant="secondary" title={`Show more (${data.length - limit} left)`} onPress={() => setLimit(limit + ROWS_SHOWN)} /> : null}
        </View>;
    }

    const entries = Object.entries(data);
    const nested = ([, value]) => value !== null && typeof value === 'object';

    return <View style={{ gap: 8, alignSelf: 'stretch' }}>
        <KeyValues rows={entries.filter((entry) => !nested(entry)).map(([key, value]) => [humanize(key), <DataView data={value} />])} />
        {entries.filter(nested).map(([key, value]) => <View key={key} style={{ gap: 6 }}>
            <Text style={{ color: colors.muted, fontSize: 11, fontWeight: '800', textTransform: 'uppercase' }}>{humanize(key)}</Text>
            <DataView data={value} />
        </View>)}
    </View>;
}

/** Runs one API call and keeps its result; used by the calculator-style panels. */
export function useCall(api) {
    const [state, setState] = useState({ busy: false, error: '', data: null });
    const call = async (path, options = {}) => {
        setState({ busy: true, error: '', data: null });
        try {
            const response = await api.request(`${ERP_API}/${path}`, options);
            setState({ busy: false, error: '', data: response.data ?? response });
            return response;
        } catch (exception) {
            setState({ busy: false, error: errorMessage(exception), data: null });
            return null;
        }
    };
    return [state, call];
}

export function Result({ state, title = 'Result' }) {
    return <>
        <Notice>{state.error}</Notice>
        {state.busy ? <ActivityIndicator /> : null}
        {state.data ? <Section title={title}><DataView data={state.data} /></Section> : null}
    </>;
}

const text = (name, label, extra = {}) => ({ name, label, type: 'text', ...extra });
const num = (name, label, extra = {}) => ({ name, label, type: 'number', ...extra });
const look = (name, label, lookup, extra = {}) => ({ name, label, type: 'lookup', lookup, ...extra });

function MiniForm({ api, title, description, fields, values, setValues, label, state, onSubmit, children }) {
    const { colors } = useTheme();
    return <Card style={{ gap: 12 }}>
        <Text style={{ color: colors.text, fontSize: 15, fontWeight: '800' }}>{title}</Text>
        {description ? <Text style={{ color: colors.muted, fontSize: 13 }}>{description}</Text> : null}
        {fields.map((field) => <ErpField key={field.name} api={api} field={field} value={values[field.name] ?? ''} onChange={(name, value) => setValues((current) => ({ ...current, [name]: value }))} />)}
        <Button title={label} busy={state?.busy} onPress={onSubmit} />
        {children}
    </Card>;
}

const post = (body) => ({ method: 'POST', body: JSON.stringify(body) });

/** Dashboard chart card with the same title and subtitle as the web. */
function ChartCard({ title, description, children }) {
    const { colors } = useTheme();
    return <Card>
        <Text style={{ color: colors.text, fontSize: 16, fontWeight: '700' }}>{title}</Text>
        <Text style={{ color: colors.textSecondary, fontSize: 14, marginTop: 2, marginBottom: 12 }}>{description}</Text>
        {children}
    </Card>;
}

/** Border, background and text colours of each alert tone on the web. */
const ALERT_TONES = {
    light: { red: ['#FFE4E6', '#FFF1F2', '#9F1239'], amber: ['#FEF3C7', '#FFFBEB', '#92400E'], blue: ['#DBEAFE', '#EFF6FF', '#1E40AF'] },
    dark: { red: ['#4C1D2B', '#3B0F1A', '#FDA4AF'], amber: ['#4D3A0D', '#3A2A07', '#FCD34D'], blue: ['#1E3A8A', '#172554', '#93C5FD'] },
};

const REORDER_COLUMNS = [['item_name', 'Item', 1.4], ['store_name', 'Store', 1.1], ['qty_kg', 'On hand kg', 0.8], ['reorder_level', 'Reorder level', 0.9]];

function NeedsAttention({ alerts, rows }) {
    const { colors } = useTheme();
    const tones = ALERT_TONES[colors.mode === 'dark' ? 'dark' : 'light'];
    const line = { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 10 };

    return <ChartCard title="Needs attention" description="Items that need action today">
        {alerts.length ? <View style={{ gap: 8 }}>{alerts.map(([count, label, tone]) => {
            const [border, background, color] = tones[tone];
            return <View key={label} style={{ flexDirection: 'row', alignItems: 'center', gap: 8, borderRadius: 12, borderWidth: 1, borderColor: border, backgroundColor: background, paddingHorizontal: 12, paddingVertical: 10 }}>
                <Text style={{ flex: 1, color, fontSize: 14, textTransform: 'capitalize' }}>{label}</Text>
                <Text style={{ color, fontSize: 18, fontWeight: '800' }}>{count}</Text>
            </View>;
        })}</View> : <Text style={{ color: colors.muted, fontSize: 14, textAlign: 'center', borderRadius: 12, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.border, padding: 24 }}>All clear — nothing needs attention.</Text>}
        {rows.length ? <View style={{ marginTop: 16, gap: 8 }}>
            <Text style={{ color: colors.muted, fontSize: 12, fontWeight: '700', letterSpacing: 0.6, textTransform: 'uppercase' }}>Below reorder</Text>
            <View style={{ borderRadius: 12, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' }}>
                <View style={[line, { paddingVertical: 12, backgroundColor: colors.surfaceMuted }]}>
                    {REORDER_COLUMNS.map(([key, label, flex]) => <Text key={key} style={{ flex, color: colors.textSecondary, fontSize: 12, fontWeight: '700' }}>{label}</Text>)}
                </View>
                {rows.map((row, index) => <View key={index} style={[line, { paddingVertical: 12, borderTopWidth: 1, borderTopColor: colors.border }]}>
                    {REORDER_COLUMNS.map(([key, , flex]) => <Text key={key} style={{ flex, color: colors.text, fontSize: 12 }}>{typeof row[key] === 'number' ? formatNumber(row[key], 3) : row[key]}</Text>)}
                </View>)}
            </View>
        </View> : null}
    </ChartCard>;
}

export function DashboardPanel({ api, permissions, onNavigate, refreshKey }) {
    const { colors } = useTheme();
    const [data, setData] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        api.request(`${ERP_API}/dashboard`).then((response) => { setData(response.data); setError(''); }).catch((exception) => setError(errorMessage(exception)));
    }, [api, refreshKey]);

    if (error) return <Notice>{error}</Notice>;
    if (!data) return <ActivityIndicator />;

    const charts = data.charts ?? {};
    const open = (page, permission) => (permissions.includes(permission) ? () => onNavigate(page) : undefined);
    const todayKg = Object.values(data.production_today_kg ?? {}).reduce((sum, kg) => sum + kg, 0);
    const production = data.production_last_7_days ?? [];
    const days = [...new Set(production.map((row) => row.date))];
    const series = [...new Set(production.map((row) => row.stage))].map((stage) => ({
        name: humanize(stage),
        values: Object.fromEntries(days.map((day) => [shortDate(day), production.filter((row) => row.stage === stage && row.date === day).reduce((sum, row) => sum + row.kg, 0)])),
    }));
    const alerts = [
        [data.orders?.on_credit_hold, 'orders on credit hold', 'red'], [data.qc_holds, 'items on QC hold', 'red'], [data.stock?.below_reorder, 'items below reorder level', 'amber'], [data.pending_grns, 'GRNs awaiting acceptance', 'amber'],
        [data.maintenance?.open_breakdowns, 'open breakdowns', 'red'], [data.maintenance?.pm_due, 'preventive maintenance due', 'amber'], [data.dispatch_pending, 'dispatches pending', 'blue'],
    ].filter(([count]) => count > 0);
    const tiles = [
        { title: 'Sales this month', value: rupees(data.sales?.month), hint: `Today ${rupees(data.sales?.today)}`, tint: 'blue', onView: open('ERP Sales', 'erp.sales-orders.view') },
        { title: 'Open orders', value: data.orders?.open ?? 0, hint: `Worth ${rupees(data.orders?.open_value)}`, tint: 'violet', onView: open('ERP Sales', 'erp.sales-orders.view') },
        { title: 'Receivables', value: rupees(data.receivables?.outstanding), hint: `Overdue ${rupees(data.receivables?.overdue)}`, tint: 'green', onView: open('ERP Dispatch', 'erp.dispatches.view') },
        { title: 'Stock value', value: rupees(data.stock?.value), hint: `${data.stock?.below_reorder ?? 0} below reorder`, tint: 'green', onView: open('ERP Inventory', 'erp.stock.view') },
        { title: 'Produced today', value: formatNumber(todayKg, 1), hint: 'kg, verified entries', tint: 'blue', onView: open('ERP Production', 'erp.production-entries.view') },
        { title: 'Wastage this month', value: `${formatNumber(data.wastage_percent_month, 2)}%`, hint: 'Of input weight', tint: 'amber', onView: open('ERP Production', 'erp.production-entries.view') },
        { title: 'Downtime this month', value: `${formatNumber((data.maintenance?.downtime_minutes_month ?? 0) / 60, 1)} h`, hint: `${data.maintenance?.open_breakdowns ?? 0} open breakdowns`, tint: 'amber', onView: open('ERP Maintenance', 'erp.breakdowns.view') },
        { title: 'Dispatch pending', value: data.dispatch_pending ?? 0, hint: 'Planned, loading or loaded', tint: 'violet', onView: open('ERP Dispatch', 'erp.dispatches.view') },
    ];

    return <View style={{ gap: 12 }}>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>{tiles.map((tile) => <Stat key={tile.title} {...tile} />)}</View>
        <ChartCard title="Sales trend" description="Taxable invoice value, last 6 months"><AreaChart data={charts.sales_trend} /></ChartCard>
        <ChartCard title="Production — last 7 days" description="Output in kg by stage"><GroupedBarChart categories={days.map(shortDate)} series={series} /></ChartCard>
        <ChartCard title="Sales orders by status" description="Excluding cancelled"><DonutChart data={charts.orders_by_status} centerLabel="orders" /></ChartCard>
        <ChartCard title="Receivables ageing" description="Outstanding by days overdue"><BarChart data={charts.receivable_ageing} color="#f59e0b" /></ChartCard>
        <ChartCard title="Stock by store" description="Weight on hand (kg)"><HorizontalBars data={charts.stock_by_store} format={(value) => `${formatNumber(value, 0)} kg`} /></ChartCard>
        <NeedsAttention alerts={alerts} rows={data.stock?.items_below_reorder ?? []} />
    </View>;
}

export function StockPanel({ api, permissions, refreshKey }) {
    const [summary, setSummary] = useState(null);
    const [search, setSearch] = useState('');
    const [error, setError] = useState('');
    const [adjust, setAdjust] = useState({});
    const [transfer, setTransfer] = useState({});
    const [adjustState, callAdjust] = useCall(api);
    const [transferState, callTransfer] = useCall(api);
    const load = useCallback(() => api.request(`${ERP_API}/stock/summary`).then((response) => { setSummary(response.data); setError(''); }).catch((exception) => setError(errorMessage(exception))), [api]);
    useEffect(() => { load(); }, [load, refreshKey]);
    const term = search.trim().toLowerCase();
    const matches = (summary ?? []).filter((row) => !term || Object.values(row).some((value) => String(value).toLowerCase().includes(term)));

    return <View style={{ gap: 12 }}>
        <Notice>{error}</Notice>
        {permissions.includes('erp.stock.adjust') ? <MiniForm api={api} title="Stock adjustment" description="Use a negative quantity to reduce stock. A reason is mandatory and the change is audited." label="Post adjustment" state={adjustState} values={adjust} setValues={setAdjust}
            fields={[look('item_id', 'Item', 'items'), look('store_id', 'Store', 'stores'), num('qty_kg', 'Qty kg', { min: null }), num('qty_pcs', 'Qty pcs', { min: null }), text('reason', 'Reason')]}
            onSubmit={async () => { if (await callAdjust('stock/adjust', post(clean(adjust)))) load(); }}><Result state={adjustState} title="Adjustment posted" /></MiniForm> : null}
        {permissions.includes('erp.stock.transfer') ? <MiniForm api={api} title="Inter-store transfer" label="Transfer" state={transferState} values={transfer} setValues={setTransfer}
            fields={[look('item_id', 'Item', 'items'), look('from_store_id', 'From store', 'stores'), look('to_store_id', 'To store', 'stores'), num('qty_kg', 'Qty kg'), num('qty_pcs', 'Qty pcs')]}
            onSubmit={async () => { if (await callTransfer('stock/transfer', post(clean(transfer)))) load(); }}><Result state={transferState} title="Transfer posted" /></MiniForm> : null}
        <Section title="Stock balance (kg and pieces)">
            <SearchBox placeholder="Search stock…" value={search} onChangeText={setSearch} />
            {summary ? <DataView key={term} data={matches} /> : error ? null : <ActivityIndicator />}
        </Section>
    </View>;
}

export function PlanningPanel({ api, permissions }) {
    const [calc, setCalc] = useState({});
    const [order, setOrder] = useState({});
    const [calcState, call] = useCall(api);
    const [orderState, callOrder] = useCall(api);
    const generate = (path) => callOrder(`planning/${path}`, post({ sales_order_id: Number(order.sales_order_id) }));

    return <View style={{ gap: 12 }}>
        <MiniForm api={api} title="Planning calculator" description="Backward-calculates bales, stitching, fabric, tape and granule from the bag quantity, after wastage and free finished stock." label="Calculate" state={calcState} values={calc} setValues={setCalc}
            fields={[look('bag_spec_id', 'Bag spec', 'bag-specs'), num('qty_bags', 'Bags required'), look('recipe_id', 'Recipe (optional)', 'recipes'), num('free_stock', 'Free finished stock')]}
            onSubmit={() => call('planning/calculate', post(clean(calc)))}><Result state={calcState} title="Requirement" /></MiniForm>
        <MiniForm api={api} title="Sales order planning" description="Check material shortage for a confirmed order, then generate the work order chain or a purchase indent." label="Material requirement" state={orderState} values={order} setValues={setOrder}
            fields={[look('sales_order_id', 'Sales order', 'sales-orders')]} onSubmit={() => (order.sales_order_id ? callOrder(`planning/requirements/${order.sales_order_id}`) : null)}>
            {permissions.includes('erp.planning.generate') && order.sales_order_id ? <>
                <Button variant="secondary" title="Generate work orders" disabled={orderState.busy} onPress={() => generate('generate-work-orders')} />
                <Button variant="secondary" title="Raise purchase indent" disabled={orderState.busy} onPress={() => generate('generate-indent')} />
            </> : null}
            <Result state={orderState} title="Plan" />
        </MiniForm>
    </View>;
}

export function CostingPanel({ api }) {
    const [quote, setQuote] = useState({ margin_percent: 10 });
    const [simulate, setSimulate] = useState({});
    const [spec, setSpec] = useState({});
    const [quoteState, callQuote] = useCall(api);
    const [simState, callSim] = useCall(api);
    const [specState, callSpec] = useCall(api);

    return <View style={{ gap: 12 }}>
        <MiniForm api={api} title="Standard cost per bag" label="Show cost" state={specState} values={spec} setValues={setSpec} fields={[look('bag_spec_id', 'Bag spec', 'bag-specs')]}
            onSubmit={() => (spec.bag_spec_id ? callSpec(`costing/standard/${spec.bag_spec_id}`) : null)}><Result state={specState} title="Standard cost" /></MiniForm>
        <MiniForm api={api} title="Price quote" label="Quote" state={quoteState} values={quote} setValues={setQuote}
            fields={[look('bag_spec_id', 'Bag spec', 'bag-specs'), num('qty_bags', 'Bags'), num('margin_percent', 'Margin %'), look('recipe_id', 'Recipe (optional)', 'recipes')]}
            onSubmit={() => callQuote('costing/quote', post(clean(quote)))}><Result state={quoteState} title="Quote" /></MiniForm>
        <MiniForm api={api} title="Raw-material price simulation" description="See how a new rate for an item moves the cost of every bag spec that uses it." label="Simulate" state={simState} values={simulate} setValues={setSimulate}
            fields={[look('item_id', 'Item', 'items'), num('new_rate', 'New rate per kg')]} onSubmit={() => callSim('costing/simulate', post(clean(simulate)))}><Result state={simState} title="Impact" /></MiniForm>
    </View>;
}

export function TraceabilityPanel({ api }) {
    const [back, setBack] = useState({ type: 'bale' });
    const [lot, setLot] = useState({});
    const [backState, callBack] = useCall(api);
    const [lotState, callLot] = useCall(api);

    return <View style={{ gap: 12 }}>
        <MiniForm api={api} title="Backward trace" description="Scan or type a bale, roll, bobbin or lot code to find the stitching, fabric, tape, granule lots and suppliers behind it." label="Trace" state={backState} values={back} setValues={setBack}
            fields={[{ name: 'type', label: 'Type', type: 'select', choices: ['bale', 'roll', 'bobbin', 'lot'], required: true }, text('code', 'Code', { upper: true, scan: true })]}
            onSubmit={() => callBack(`traceability/backward?${toQuery(back)}`)}><Result state={backState} title="Origin" /></MiniForm>
        <MiniForm api={api} title="Forward trace (recall)" description="From a granule or fabric lot, list every bale and customer it reached." label="Trace" state={lotState} values={lot} setValues={setLot}
            fields={[look('lot_id', 'Lot', 'lots')]} onSubmit={() => (lot.lot_id ? callLot(`traceability/forward/${lot.lot_id}`) : null)}><Result state={lotState} title="Destinations" /></MiniForm>
    </View>;
}

export function ReportsPanel({ api }) {
    const [range, setRange] = useState({});
    const [ageing, callAgeing] = useCall(api);
    const [balance, callBalance] = useCall(api);

    return <View style={{ gap: 12 }}>
        <MiniForm api={api} title="Receivables ageing" label="Run report" state={ageing} values={{}} setValues={() => {}} fields={[]} onSubmit={() => callAgeing('reports/receivables-ageing')}><Result state={ageing} title="Ageing buckets" /></MiniForm>
        <MiniForm api={api} title="Material balance" label="Run report" state={balance} values={range} setValues={setRange} fields={[{ name: 'from', label: 'From', type: 'date' }, { name: 'to', label: 'To', type: 'date' }]}
            onSubmit={() => callBalance(`reports/material-balance?${toQuery(range)}`)}><Result state={balance} title="Input vs output vs wastage" /></MiniForm>
    </View>;
}
