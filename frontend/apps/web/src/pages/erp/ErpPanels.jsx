import React, { useEffect, useState } from 'react';
import { Alert, Button, Card, EmptyState, Icon, LoadingState } from '../../components/ui/index.jsx';
import { AreaChart, BarChart, DonutChart, GroupedBarChart, HorizontalBars } from './ErpCharts.jsx';
import { ERP_API, ErpField, clearLookupCache, firstError, formatNumber, humanize, toQuery } from './erpCommon.jsx';

/** Renders any API result: arrays of objects as tables, objects as key/value lists. */
export function DataView({ data, depth = 0 }) {
    if (data === null || data === undefined || data === '') return <span className="text-slate-400">—</span>;
    if (Array.isArray(data)) {
        if (!data.length) return <span className="text-slate-400">None</span>;
        if (typeof data[0] !== 'object') return <span>{data.join(', ')}</span>;
        const keys = [...new Set(data.flatMap((row) => Object.keys(row)))].filter((key) => typeof data[0][key] !== 'object' || data[0][key] === null);
        return <div className="overflow-x-auto rounded-xl border border-slate-200"><table className="w-full text-left text-xs"><thead className="bg-slate-50 text-slate-500"><tr>{keys.map((key) => <th key={key} className="px-3 py-2 font-semibold">{humanize(key)}</th>)}</tr></thead>
            <tbody>{data.map((row, index) => <tr key={index} className="border-t border-slate-100">{keys.map((key) => <td key={key} className="px-3 py-2"><DataView data={row[key]} depth={depth + 1} /></td>)}</tr>)}</tbody></table></div>;
    }
    if (typeof data === 'object') {
        return <dl className={`grid gap-x-6 gap-y-3 ${depth ? '' : 'sm:grid-cols-2'}`}>{Object.entries(data).map(([key, value]) => <div key={key} className={typeof value === 'object' && value !== null ? 'sm:col-span-2' : ''}><dt className="text-xs uppercase tracking-wide text-slate-400">{humanize(key)}</dt><dd className="text-sm font-medium text-slate-800"><DataView data={value} depth={depth + 1} /></dd></div>)}</dl>;
    }
    if (typeof data === 'number') return <span>{formatNumber(data, 3)}</span>;
    if (typeof data === 'boolean') return <span>{data ? 'Yes' : 'No'}</span>;
    return <span>{String(data)}</span>;
}

/** Runs one API call and shows its result; used by the small calculator-style panels. */
function useCall(api) {
    const [state, setState] = useState({ busy: false, error: '', data: null });
    const call = async (path, options = {}) => {
        setState({ busy: true, error: '', data: null });
        try {
            const response = await api.request(`${ERP_API}/${path}`, options);
            clearLookupCache();
            setState({ busy: false, error: '', data: response.data ?? response });
            return response;
        } catch (exception) {
            setState({ busy: false, error: firstError(exception), data: null });
            return null;
        }
    };
    return [state, call];
}

function Result({ state, title = 'Result' }) {
    return <>{state.error && <Alert>{state.error}</Alert>}{state.busy && <LoadingState label="Working…" />}{state.data && <Card><h3 className="mb-3 font-semibold text-slate-900">{title}</h3><DataView data={state.data} /></Card>}</>;
}

const text = (name, label, extra = {}) => ({ name, label, type: 'text', ...extra });
const num = (name, label, extra = {}) => ({ name, label, type: 'number', ...extra });
const look = (name, label, lookup, extra = {}) => ({ name, label, type: 'lookup', lookup, ...extra });

function MiniForm({ api, fields, values, setValues, onSubmit, label, busy }) {
    return <form onSubmit={(event) => { event.preventDefault(); onSubmit(); }} className="grid gap-4 sm:grid-cols-3">
        {fields.map((field) => <ErpField key={field.name} api={api} field={{ ...field, wide: false }} value={values[field.name]} onChange={(name, value) => setValues((current) => ({ ...current, [name]: value }))} />)}
        <div className="flex items-end"><Button disabled={busy}>{label}</Button></div>
    </form>;
}

const clean = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== '' && value !== null && value !== undefined).map(([key, value]) => [key, Number.isNaN(Number(value)) ? value : Number(value)]));

function Kpi({ label, value, hint, tone = 'blue', onOpen }) {
    const tones = { blue: 'border-blue-100 bg-blue-50/70', amber: 'border-amber-100 bg-amber-50/70', green: 'border-emerald-100 bg-emerald-50/70', red: 'border-rose-100 bg-rose-50/70', violet: 'border-violet-100 bg-violet-50/70' };
    const body = <><p className="text-sm font-semibold text-slate-600">{label}</p><p className="mt-3 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">{value}</p>{hint && <p className="mt-1 text-xs font-medium text-slate-500">{hint}</p>}{onOpen && <p className="mt-2 text-xs font-semibold text-slate-500">View all →</p>}</>;
    const className = `rounded-2xl border p-4 text-left sm:p-5 ${tones[tone]}`;
    return onOpen ? <button type="button" onClick={onOpen} className={`${className} transition hover:-translate-y-0.5 hover:shadow-lg`}>{body}</button> : <div className={className}>{body}</div>;
}

const rupees = (value) => `₹${Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 2 }).format(value ?? 0)}`;
const shortDate = (value) => new Date(`${value}T00:00:00`).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' });

export function DashboardPanel({ api, permissions = [], onNavigate }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const load = () => api.request(`${ERP_API}/dashboard`).then((response) => setData(response.data)).catch((exception) => setError(firstError(exception)));
    useEffect(() => { load(); }, [api]);
    if (error) return <Alert>{error}</Alert>;
    if (!data) return <LoadingState label="Loading dashboard…" />;

    const charts = data.charts ?? {};
    const open = (page, permission) => (onNavigate && permissions.includes(permission) ? () => onNavigate(page) : undefined);
    const days = [...new Set((data.production_last_7_days ?? []).map((row) => row.date))];
    const stages = [...new Set((data.production_last_7_days ?? []).map((row) => row.stage))];
    const productionSeries = stages.map((stage) => ({ name: humanize(stage), values: Object.fromEntries(days.map((day) => [shortDate(day), (data.production_last_7_days ?? []).filter((row) => row.stage === stage && row.date === day).reduce((sum, row) => sum + row.kg, 0)])) }));
    const todayKg = Object.values(data.production_today_kg ?? {}).reduce((sum, kg) => sum + kg, 0);
    const alerts = [
        [data.orders?.on_credit_hold, 'orders on credit hold', 'red'], [data.qc_holds, 'items on QC hold', 'red'], [data.stock?.below_reorder, 'items below reorder level', 'amber'], [data.pending_grns, 'GRNs awaiting acceptance', 'amber'],
        [data.maintenance?.open_breakdowns, 'open breakdowns', 'red'], [data.maintenance?.pm_due, 'preventive maintenance due', 'amber'], [data.dispatch_pending, 'dispatches pending', 'blue'],
    ].filter(([count]) => count > 0);

    return <section className="space-y-5">
        <div className="flex justify-end"><Button size="small" variant="secondary" onClick={load}><Icon name="overview" size={14} />Refresh</Button></div>
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Kpi label="Sales this month" value={rupees(data.sales?.month)} hint={`Today ${rupees(data.sales?.today)}`} tone="blue" onOpen={open('ERP Sales', 'erp.sales-orders.view')} />
            <Kpi label="Open orders" value={data.orders?.open ?? 0} hint={`Worth ${rupees(data.orders?.open_value)}`} tone="violet" onOpen={open('ERP Sales', 'erp.sales-orders.view')} />
            <Kpi label="Receivables outstanding" value={rupees(data.receivables?.outstanding)} hint={`Overdue ${rupees(data.receivables?.overdue)}`} tone={data.receivables?.overdue > 0 ? 'red' : 'green'} onOpen={open('ERP Dispatch', 'erp.dispatches.view')} />
            <Kpi label="Stock value" value={rupees(data.stock?.value)} hint={`${data.stock?.below_reorder ?? 0} below reorder`} tone="green" onOpen={open('ERP Inventory', 'erp.stock.view')} />
            <Kpi label="Produced today" value={`${formatNumber(todayKg, 1)} kg`} hint="Verified entries" tone="blue" onOpen={open('ERP Production', 'erp.production-entries.view')} />
            <Kpi label="Wastage this month" value={`${formatNumber(data.wastage_percent_month, 2)}%`} hint="Of input weight" tone={data.wastage_percent_month > 5 ? 'red' : 'amber'} onOpen={open('ERP Production', 'erp.production-entries.view')} />
            <Kpi label="Downtime this month" value={`${formatNumber((data.maintenance?.downtime_minutes_month ?? 0) / 60, 1)} h`} hint={`${data.maintenance?.open_breakdowns ?? 0} open breakdowns`} tone="amber" onOpen={open('ERP Maintenance', 'erp.breakdowns.view')} />
            <Kpi label="Dispatch pending" value={data.dispatch_pending ?? 0} hint="Planned, loading or loaded" tone="violet" onOpen={open('ERP Dispatch', 'erp.dispatches.view')} />
        </div>

        <div className="grid gap-5 xl:grid-cols-2">
            <Card><h3 className="font-semibold text-slate-900">Sales trend</h3><p className="mb-3 text-sm text-slate-500">Taxable invoice value, last 6 months</p><AreaChart data={charts.sales_trend} format={rupees} /></Card>
            <Card><h3 className="font-semibold text-slate-900">Production — last 7 days</h3><p className="mb-3 text-sm text-slate-500">Output in kg by stage</p><GroupedBarChart categories={days.map(shortDate)} series={productionSeries} /></Card>
            <Card><h3 className="font-semibold text-slate-900">Sales orders by status</h3><p className="mb-3 text-sm text-slate-500">Excluding cancelled</p><DonutChart data={charts.orders_by_status} centerLabel="orders" /></Card>
            <Card><h3 className="font-semibold text-slate-900">Receivables ageing</h3><p className="mb-3 text-sm text-slate-500">Outstanding by days overdue</p><BarChart data={charts.receivable_ageing} format={rupees} color="#f59e0b" /></Card>
            <Card><h3 className="font-semibold text-slate-900">Stock by store</h3><p className="mb-3 text-sm text-slate-500">Weight on hand (kg)</p><HorizontalBars data={charts.stock_by_store} format={(value) => `${formatNumber(value, 0)} kg`} /></Card>
            <Card><h3 className="font-semibold text-slate-900">Needs attention</h3><p className="mb-3 text-sm text-slate-500">Items that need action today</p>{alerts.length ? <ul className="space-y-2">{alerts.map(([count, text, tone]) => <li key={text} className={`flex items-center justify-between rounded-xl border px-3 py-2.5 text-sm ${tone === 'red' ? 'border-rose-100 bg-rose-50 text-rose-800' : tone === 'amber' ? 'border-amber-100 bg-amber-50 text-amber-800' : 'border-blue-100 bg-blue-50 text-blue-800'}`}><span className="capitalize">{text}</span><span className="text-lg font-bold">{count}</span></li>)}</ul> : <p className="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500">All clear — nothing needs attention.</p>}
                {data.stock?.items_below_reorder?.length > 0 && <div className="mt-4"><p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-400">Below reorder</p><DataView data={data.stock.items_below_reorder.map((row) => ({ item: row.item_name, store: row.store_name, on_hand_kg: row.qty_kg, reorder_level: row.reorder_level }))} /></div>}</Card>
        </div>
    </section>;
}

export function StockPanel({ api, permissions }) {
    const [summary, setSummary] = useState(null);
    const [error, setError] = useState('');
    const [adjust, setAdjust] = useState({});
    const [transfer, setTransfer] = useState({});
    const [adjustState, callAdjust] = useCall(api);
    const [transferState, callTransfer] = useCall(api);
    const load = () => api.request(`${ERP_API}/stock/summary`).then((response) => setSummary(response.data)).catch((exception) => setError(firstError(exception)));
    useEffect(() => { load(); }, [api]);

    return <section className="space-y-5">
        {error && <Alert>{error}</Alert>}
        <Card><div className="mb-3 flex items-center justify-between"><h3 className="font-semibold text-slate-900">Stock balance (kg and pieces)</h3><Button size="small" variant="secondary" onClick={load}><Icon name="overview" size={14} />Refresh</Button></div>{summary ? <DataView data={summary} /> : <LoadingState />}</Card>
        {permissions.includes('erp.stock.adjust') && <Card><h3 className="mb-3 font-semibold text-slate-900">Stock adjustment</h3><p className="mb-3 text-sm text-slate-500">Use a negative quantity to reduce stock. A reason is mandatory and the change is audited.</p>
            <MiniForm api={api} busy={adjustState.busy} label="Post adjustment" values={adjust} setValues={setAdjust} fields={[look('item_id', 'Item', 'items'), look('store_id', 'Store', 'stores'), num('qty_kg', 'Qty kg'), num('qty_pcs', 'Qty pcs'), text('reason', 'Reason')]} onSubmit={async () => { if (await callAdjust('stock/adjust', { method: 'POST', body: JSON.stringify(clean(adjust)) })) load(); }} />
            <div className="mt-3"><Result state={adjustState} title="Adjustment posted" /></div></Card>}
        {permissions.includes('erp.stock.transfer') && <Card><h3 className="mb-3 font-semibold text-slate-900">Inter-store transfer</h3>
            <MiniForm api={api} busy={transferState.busy} label="Transfer" values={transfer} setValues={setTransfer} fields={[look('item_id', 'Item', 'items'), look('from_store_id', 'From store', 'stores'), look('to_store_id', 'To store', 'stores'), num('qty_kg', 'Qty kg'), num('qty_pcs', 'Qty pcs')]} onSubmit={async () => { if (await callTransfer('stock/transfer', { method: 'POST', body: JSON.stringify(clean(transfer)) })) load(); }} />
            <div className="mt-3"><Result state={transferState} title="Transfer posted" /></div></Card>}
    </section>;
}

export function PlanningPanel({ api, permissions }) {
    const [calc, setCalc] = useState({});
    const [order, setOrder] = useState({});
    const [calcState, call] = useCall(api);
    const [orderState, callOrder] = useCall(api);

    return <section className="space-y-5">
        <Card><h3 className="mb-1 font-semibold text-slate-900">Planning calculator</h3><p className="mb-3 text-sm text-slate-500">Backward-calculates bales, stitching, fabric, tape and granule from the bag quantity, after wastage and free finished stock.</p>
            <MiniForm api={api} busy={calcState.busy} label="Calculate" values={calc} setValues={setCalc} fields={[look('bag_spec_id', 'Bag spec', 'bag-specs'), num('qty_bags', 'Bags required'), look('recipe_id', 'Recipe (optional)', 'recipes'), num('free_stock', 'Free finished stock')]} onSubmit={() => call('planning/calculate', { method: 'POST', body: JSON.stringify(clean(calc)) })} />
            <div className="mt-3"><Result state={calcState} title="Requirement" /></div></Card>
        <Card><h3 className="mb-1 font-semibold text-slate-900">Sales order planning</h3><p className="mb-3 text-sm text-slate-500">Check material shortage for a confirmed order, then generate the work order chain or a purchase indent.</p>
            <MiniForm api={api} busy={orderState.busy} label="Material requirement" values={order} setValues={setOrder} fields={[look('sales_order_id', 'Sales order', 'sales-orders')]} onSubmit={() => callOrder(`planning/requirements/${order.sales_order_id}`)} />
            {permissions.includes('erp.planning.generate') && order.sales_order_id && <div className="mt-3 flex flex-wrap gap-2">
                <Button variant="secondary" onClick={() => callOrder('planning/generate-work-orders', { method: 'POST', body: JSON.stringify({ sales_order_id: Number(order.sales_order_id) }) })}>Generate work orders</Button>
                <Button variant="secondary" onClick={() => callOrder('planning/generate-indent', { method: 'POST', body: JSON.stringify({ sales_order_id: Number(order.sales_order_id) }) })}>Raise purchase indent</Button></div>}
            <div className="mt-3"><Result state={orderState} title="Plan" /></div></Card>
    </section>;
}

export function CostingPanel({ api }) {
    const [quote, setQuote] = useState({ margin_percent: 10 });
    const [simulate, setSimulate] = useState({});
    const [spec, setSpec] = useState({});
    const [quoteState, callQuote] = useCall(api);
    const [simState, callSim] = useCall(api);
    const [specState, callSpec] = useCall(api);

    return <section className="space-y-5">
        <Card><h3 className="mb-3 font-semibold text-slate-900">Standard cost per bag</h3>
            <MiniForm api={api} busy={specState.busy} label="Show cost" values={spec} setValues={setSpec} fields={[look('bag_spec_id', 'Bag spec', 'bag-specs')]} onSubmit={() => callSpec(`costing/standard/${spec.bag_spec_id}`)} /><div className="mt-3"><Result state={specState} title="Standard cost" /></div></Card>
        <Card><h3 className="mb-3 font-semibold text-slate-900">Price quote</h3>
            <MiniForm api={api} busy={quoteState.busy} label="Quote" values={quote} setValues={setQuote} fields={[look('bag_spec_id', 'Bag spec', 'bag-specs'), num('qty_bags', 'Bags'), num('margin_percent', 'Margin %'), look('recipe_id', 'Recipe (optional)', 'recipes')]} onSubmit={() => callQuote('costing/quote', { method: 'POST', body: JSON.stringify(clean(quote)) })} /><div className="mt-3"><Result state={quoteState} title="Quote" /></div></Card>
        <Card><h3 className="mb-1 font-semibold text-slate-900">Raw-material price simulation</h3><p className="mb-3 text-sm text-slate-500">See how a new rate for an item moves the cost of every bag spec that uses it.</p>
            <MiniForm api={api} busy={simState.busy} label="Simulate" values={simulate} setValues={setSimulate} fields={[look('item_id', 'Item', 'items'), num('new_rate', 'New rate per kg')]} onSubmit={() => callSim('costing/simulate', { method: 'POST', body: JSON.stringify(clean(simulate)) })} /><div className="mt-3"><Result state={simState} title="Impact" /></div></Card>
    </section>;
}

export function TraceabilityPanel({ api }) {
    const [back, setBack] = useState({ type: 'bale' });
    const [lot, setLot] = useState({});
    const [backState, callBack] = useCall(api);
    const [lotState, callLot] = useCall(api);

    return <section className="space-y-5">
        <Card><h3 className="mb-1 font-semibold text-slate-900">Backward trace</h3><p className="mb-3 text-sm text-slate-500">Scan or type a bale, roll, bobbin or lot code to find the stitching, fabric, tape, granule lots and suppliers behind it.</p>
            <MiniForm api={api} busy={backState.busy} label="Trace" values={back} setValues={setBack} fields={[{ name: 'type', label: 'Type', type: 'select', choices: ['bale', 'roll', 'bobbin', 'lot'] }, text('code', 'Code')]} onSubmit={() => callBack(`traceability/backward?${toQuery(back)}`)} /><div className="mt-3"><Result state={backState} title="Origin" /></div></Card>
        <Card><h3 className="mb-1 font-semibold text-slate-900">Forward trace (recall)</h3><p className="mb-3 text-sm text-slate-500">From a granule or fabric lot, list every bale and customer it reached.</p>
            <MiniForm api={api} busy={lotState.busy} label="Trace" values={lot} setValues={setLot} fields={[look('lot_id', 'Lot', 'lots')]} onSubmit={() => callLot(`traceability/forward/${lot.lot_id}`)} /><div className="mt-3"><Result state={lotState} title="Destinations" /></div></Card>
    </section>;
}

export function ReportsPanel({ api }) {
    const [range, setRange] = useState({});
    const [ageing, callAgeing] = useCall(api);
    const [balance, callBalance] = useCall(api);

    return <section className="space-y-5">
        <Card><h3 className="mb-3 font-semibold text-slate-900">Receivables ageing</h3><Button onClick={() => callAgeing('reports/receivables-ageing')}>Run report</Button><div className="mt-3"><Result state={ageing} title="Ageing buckets" /></div></Card>
        <Card><h3 className="mb-3 font-semibold text-slate-900">Material balance</h3>
            <MiniForm api={api} busy={balance.busy} label="Run report" values={range} setValues={setRange} fields={[{ name: 'from', label: 'From', type: 'date' }, { name: 'to', label: 'To', type: 'date' }]} onSubmit={() => callBalance(`reports/material-balance?${toQuery(range)}`)} /><div className="mt-3"><Result state={balance} title="Input vs output vs wastage" /></div></Card>
    </section>;
}

const STAGE_OUTPUT = { extrusion: 'bobbins', weaving: 'rolls', stitching: 'output', packing: 'bales' };
const INPUT_LOOKUP = { lot: 'lots', bobbin: 'bobbins', roll: 'fabric-rolls', stitched: 'production-entries' };

function Repeater({ api, title, rows, setRows, fields, blank }) {
    return <div className="sm:col-span-2"><div className="mb-2 flex items-center justify-between"><h3 className="text-sm font-semibold text-slate-800">{title}</h3><Button type="button" size="small" variant="secondary" onClick={() => setRows([...rows, { ...blank }])}><Icon name="plus" size={14} />Add</Button></div>
        <div className="space-y-2">{rows.map((row, index) => <div key={index} className="grid items-start gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-4">
            {fields.map((field) => {
                const dynamic = typeof field === 'function' ? field(row) : field;
                return <ErpField key={dynamic.name} api={api} compact field={dynamic} value={row[dynamic.name]} onChange={(name, value) => setRows(rows.map((item, position) => (position === index ? { ...item, [name]: value } : item)))} />;
            })}
            <div className="flex justify-end"><Button type="button" size="small" variant="ghost" onClick={() => setRows(rows.filter((_, position) => position !== index))}>Remove</Button></div></div>)}</div></div>;
}

/** Shop-floor entry: consume inputs, record outputs per stage, wastage; saves a draft, then submit/verify posts stock. */
export function ProductionEntryPanel({ api, permissions, onSaved }) {
    const [header, setHeader] = useState({ entry_date: new Date().toISOString().slice(0, 10) });
    const [stage, setStage] = useState('extrusion');
    const [inputs, setInputs] = useState([{ type: 'lot' }]);
    const [outputs, setOutputs] = useState([]);
    const [wastages, setWastages] = useState([]);
    const [state, call] = useCall(api);
    const key = React.useMemo(() => `web-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`, [state.data]);
    const outputKey = STAGE_OUTPUT[stage];
    const sourceType = { extrusion: 'lot', weaving: 'bobbin', stitching: 'roll', packing: 'stitched' }[stage];
    const outputFields = {
        bobbins: [num('net_kg', 'Net kg'), text('bobbin_no', 'Bobbin no. (auto)'), num('denier', 'Denier'), text('colour', 'Colour')],
        rolls: [num('meters', 'Meters'), num('net_kg', 'Net kg'), text('roll_no', 'Roll no. (auto)'), num('width_cm', 'Width cm')],
        bales: [num('bag_count', 'Bags'), num('net_kg', 'Net kg'), num('gross_kg', 'Gross kg'), text('bale_no', 'Bale no. (auto)')],
    }[outputKey] ?? [];

    function build() {
        const body = clean(header);
        body.idempotency_key = key;
        body.inputs = inputs.map((row) => ({ ...clean(row), type: row.type })).filter((row) => row.id);
        if (outputKey === 'output') { body.output_pcs = header.output_pcs ? Number(header.output_pcs) : null; body.output_kg = header.output_kg ? Number(header.output_kg) : null; } else if (outputs.length) body[outputKey] = outputs.map(clean);
        body.wastages = wastages.map(clean);
        return body;
    }

    async function save(then) {
        const response = await call('production-entries', { method: 'POST', body: JSON.stringify(build()) });
        if (!response) return;
        const id = response.data?.id;
        if (then && id) { await call(`production-entries/${id}/${then}`, { method: 'POST' }); }
        onSaved?.();
    }

    return <Card><form onSubmit={(event) => { event.preventDefault(); save(null); }} className="grid gap-4 sm:grid-cols-3">
        <div className="sm:col-span-3"><h3 className="font-semibold text-slate-900">Production entry</h3><p className="text-sm text-slate-500">Pick the stage, list what was consumed and what was produced. Save as a draft, then submit and verify to post stock.</p></div>
        <label className="block text-sm font-medium text-slate-700">Stage<select className="field" value={stage} onChange={(event) => { setStage(event.target.value); setOutputs([]); setInputs([{ type: { extrusion: 'lot', weaving: 'bobbin', stitching: 'roll', packing: 'stitched' }[event.target.value] }]); }}>{Object.keys(STAGE_OUTPUT).map((name) => <option key={name} value={name}>{humanize(name)}</option>)}</select></label>
        {[look('work_order_id', 'Work order', 'work-orders', { required: true }), look('machine_id', 'Machine', 'machines'), look('shift_id', 'Shift', 'shifts'), look('operator_id', 'Operator', 'employees'), { name: 'entry_date', label: 'Date', type: 'date', required: true }, num('run_minutes', 'Run minutes'), num('downtime_minutes', 'Downtime minutes')]
            .map((field) => <ErpField key={field.name} api={api} field={{ ...field, wide: false }} value={header[field.name]} onChange={(name, value) => setHeader((current) => ({ ...current, [name]: value }))} />)}
        <Repeater api={api} title="Inputs consumed" rows={inputs} setRows={setInputs} blank={{ type: sourceType }} fields={[(row) => look('id', 'Source', INPUT_LOOKUP[row.type ?? sourceType]), num('qty_kg', 'Qty kg'), num('qty_pcs', 'Qty pcs')]} />
        {outputKey === 'output'
            ? [num('output_pcs', 'Stitched pieces'), num('output_kg', 'Output kg')].map((field) => <ErpField key={field.name} api={api} field={field} value={header[field.name]} onChange={(name, value) => setHeader((current) => ({ ...current, [name]: value }))} />)
            : <Repeater api={api} title={`Output ${outputKey}`} rows={outputs} setRows={setOutputs} blank={{}} fields={outputFields} />}
        <Repeater api={api} title="Wastage" rows={wastages} setRows={setWastages} blank={{}} fields={[look('reason_code_id', 'Reason', 'reason-codes'), num('qty_kg', 'Qty kg')]} />
        <div className="flex flex-wrap justify-end gap-2 sm:col-span-3">
            <Button disabled={state.busy}>Save draft</Button>
            {permissions.includes('erp.production-entries.update') && <Button type="button" variant="secondary" disabled={state.busy} onClick={() => save('submit')}>Save and submit</Button>}
        </div>
        <div className="sm:col-span-3"><Result state={state} title="Saved entry" /></div>
    </form></Card>;
}

export function EmptyPanel({ title }) { return <EmptyState title={title} description="Nothing to show." />; }
