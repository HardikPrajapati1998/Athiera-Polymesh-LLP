import React from 'react';
import { Page, ResourceList, formatDate, money } from './kit.js';

/** Payslips the signed-in employee may see. PDF download needs a file viewer, so the figures are shown here. */
export default function PayslipsScreen({ api }) {
    return <Page title="My Payslips" breadcrumb="HRMS / Payslips" description="Your processed payslips.">
        <ResourceList api={api} endpoint="payslips" params={{ mine: 1 }} searchable={false} emptyTitle="No payslips yet" emptyDescription="Payslips appear once payroll is processed."
            item={(row) => ({ title: `${String(row.period).slice(0, 7)} · Net ${money(row.net)}`, subtitle: row.number, meta: `Gross ${money(row.gross)} · Deductions ${money(row.total_deductions)}` })}
            details={(row) => [['Payslip', row.number], ['Period', String(row.period).slice(0, 7)], ['Gross pay', money(row.gross)], ['Deductions', money(row.total_deductions)], ['Net pay', money(row.net)], ['Generated', formatDate(row.generated_at)]]} />
    </Page>;
}
