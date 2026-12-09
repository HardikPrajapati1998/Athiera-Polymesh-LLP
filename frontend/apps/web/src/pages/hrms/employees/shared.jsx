import React, { useEffect, useState } from 'react';
import { Badge } from '../../../components/ui/index.jsx';

export const GENDERS = [{ value: 'male', label: 'Male' }, { value: 'female', label: 'Female' }, { value: 'other', label: 'Other' }];
export const MARITAL = [{ value: 'single', label: 'Single' }, { value: 'married', label: 'Married' }, { value: 'divorced', label: 'Divorced' }, { value: 'widowed', label: 'Widowed' }];
export const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map((value) => ({ value, label: value }));
export const EMPLOYMENT_TYPES = [{ value: 'full_time', label: 'Full time' }, { value: 'part_time', label: 'Part time' }, { value: 'contract', label: 'Contract' }, { value: 'intern', label: 'Intern' }, { value: 'consultant', label: 'Consultant' }];
export const STATUSES = [{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }, { value: 'on_notice', label: 'On notice' }, { value: 'separated', label: 'Separated' }];
export const DOCUMENT_CATEGORIES = [
    { value: 'resume', label: 'Resume' }, { value: 'identity-proof', label: 'Identity proof' }, { value: 'address-proof', label: 'Address proof' },
    { value: 'education-certificate', label: 'Education certificates' }, { value: 'experience-certificate', label: 'Experience certificates' }, { value: 'other', label: 'Other documents' },
];

export const labelOf = (options, value) => options.find((option) => option.value === value)?.label ?? (value ? String(value).replace(/_/g, ' ') : '—');

const STATUS_TONES = { active: 'success', inactive: 'neutral', on_notice: 'warning', separated: 'danger' };

export function EmployeeStatusBadge({ status }) {
    return <Badge tone={STATUS_TONES[status] ?? 'neutral'}>{labelOf(STATUSES, status)}</Badge>;
}

export const initials = (name = '') => name.split(' ').filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || '?';

/** Downloads an authenticated file through the API client and hands it to the browser. */
export async function saveFile(api, path, fallbackName) {
    const { blob, filename } = await api.download(path);
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename ?? fallbackName;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Employee photo (fetched with the user's credentials) or initials when none exists. */
export function Avatar({ api, employee, size = 40 }) {
    const [src, setSrc] = useState(null);
    const url = employee.photo_url;

    useEffect(() => {
        if (!url) { setSrc(null); return undefined; }
        let objectUrl;
        let active = true;
        api.download(new URL(url, window.location.origin).pathname).then(({ blob }) => {
            if (!active) return;
            objectUrl = URL.createObjectURL(blob);
            setSrc(objectUrl);
        }).catch(() => setSrc(null));
        return () => { active = false; if (objectUrl) URL.revokeObjectURL(objectUrl); };
    }, [api, url]);

    const style = { width: size, height: size, fontSize: size / 2.8 };

    return src
        ? <img src={src} alt="" style={style} className="shrink-0 rounded-full object-cover" />
        : <span aria-hidden="true" style={style} className="grid shrink-0 place-items-center rounded-full bg-blue-50 font-semibold text-blue-700">{initials(employee.full_name)}</span>;
}

export const firstError = (errors) => Object.values(errors ?? {}).flat()[0];
