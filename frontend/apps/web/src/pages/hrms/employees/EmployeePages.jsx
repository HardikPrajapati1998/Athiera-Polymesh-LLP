import React, { useState } from 'react';
import { Alert, PageHeader } from '../../../components/ui/index.jsx';
import EmployeeForm from './EmployeeForm.jsx';
import EmployeeList from './EmployeeList.jsx';
import EmployeeProfile from './EmployeeProfile.jsx';

/** Employee Management: list, profile and add/edit screens (no router, so the active screen is local state). */
export default function EmployeePages({ api, permissions, self = false }) {
    const [view, setView] = useState({ name: 'list' });
    const [notice, setNotice] = useState('');
    const [problems, setProblems] = useState([]);

    if (self) return <EmployeeProfile api={api} self />;

    if (view.name === 'form') {
        return <EmployeeForm key={view.id ?? 'new'} api={api} permissions={permissions} employeeId={view.id}
            onCancel={() => setView(view.id ? { name: 'profile', id: view.id } : { name: 'list' })}
            onDone={(id, message, failures) => { setNotice(message); setProblems(failures); setView({ name: 'profile', id }); }} />;
    }

    if (view.name === 'profile') {
        return <>
            {problems.length > 0 && <Alert tone="warning" className="mb-4">The employee was saved, but some uploads failed: {problems.join('; ')}</Alert>}
            <EmployeeProfile key={view.id} api={api} employeeId={view.id} notice={notice} onBack={() => { setNotice(''); setProblems([]); setView({ name: 'list' }); }} onEdit={(id) => setView({ name: 'form', id })} />
        </>;
    }

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Employees / List" title="Employee Management" description="Search, filter and manage employee records." />
        {notice && <Alert tone="success">{notice}</Alert>}
        <EmployeeList api={api} permissions={permissions} onOpen={(id) => { setNotice(''); setView({ name: 'profile', id }); }} onEdit={(id) => setView({ name: 'form', id })} onCreate={() => setView({ name: 'form' })} />
    </section>;
}
