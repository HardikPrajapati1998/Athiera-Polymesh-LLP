import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Text } from 'react-native';
import { Notice, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { HRMS, KeyValues, Page, Section, StatusPill, formatDate, label } from './kit.js';

export default function ProfileScreen({ api }) {
    const { colors } = useTheme();
    const [employee, setEmployee] = useState(null);
    const [error, setError] = useState('');
    useEffect(() => { api.request(`${HRMS}/employees/me`).then((response) => setEmployee(response.data)).catch((exception) => setError(errorMessage(exception))); }, [api]);

    if (!employee) return <Page title="My Profile" breadcrumb="HRMS / Profile">{error ? <Notice>{error}</Notice> : <ActivityIndicator style={{ margin: 24 }} />}</Page>;
    const address = (value) => (value ? [value.line1 ?? value.address, value.city, value.state, value.postal_code].filter(Boolean).join(', ') : '—');

    return <Page title={employee.full_name} breadcrumb="HRMS / My Profile" description={`${employee.employee_code} · ${employee.designation?.name ?? ''}`}>
        <Section title="Employment"><KeyValues rows={[
            ['Status', <StatusPill status={employee.status} />], ['Company', employee.company?.name], ['Branch', employee.branch?.name], ['Department', employee.department?.name], ['Designation', employee.designation?.name],
            ['Grade', employee.grade?.name], ['Employment type', label(employee.employment_type)], ['Joining date', formatDate(employee.joining_date)], ['Confirmation date', formatDate(employee.confirmation_date)],
            ['Reporting manager', employee.reporting_manager?.full_name], ['Work location', employee.work_location],
        ]} /></Section>
        <Section title="Personal"><KeyValues rows={[
            ['Email', employee.email], ['Personal email', employee.personal_email], ['Mobile', employee.mobile], ['Gender', label(employee.gender)], ['Date of birth', formatDate(employee.date_of_birth)],
            ['Marital status', label(employee.marital_status)], ['Blood group', employee.blood_group],
        ]} /></Section>
        {employee.current || employee.permanent ? <Section title="Addresses"><KeyValues rows={[['Current', address(employee.current)], ['Permanent', address(employee.permanent)]]} /></Section> : null}
        {employee.identity ? <Section title="Identity"><KeyValues rows={[['PAN', employee.pan_number ?? employee.identity.pan_number], ['Aadhaar', employee.aadhaar_number ?? employee.identity.aadhaar_number], ['Passport', employee.passport_number ?? employee.identity.passport_number]]} /><Text style={{ color: colors.muted, fontSize: 12 }}>Numbers are masked unless you hold the identity permission.</Text></Section> : null}
    </Page>;
}
