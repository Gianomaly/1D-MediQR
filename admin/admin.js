const badgeColor = { Admitted: 'orange', Emergency: 'red', Outpatient: 'green', Discharged: 'gray', Archived: 'gray' };
const avatarColor = { Admitted: 'blue', Emergency: 'red', Outpatient: 'green', Discharged: 'gray', Archived: 'gray' };
const $ = (id) => document.getElementById(id);
const views = { patients: $('view-patients'), add: $('view-add') };
const form = $('addPatientForm');
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
let patients = [];

function esc(value) { const div = document.createElement('div'); div.textContent = value ?? ''; return div.innerHTML; }
function ageOf(dob) {
    if (!dob) return '-';
    const born = new Date(dob + 'T00:00:00'); const today = new Date();
    let age = today.getFullYear() - born.getFullYear();
    if (today < new Date(today.getFullYear(), born.getMonth(), born.getDate())) age--;
    return age;
}

function renderPatients() {
    const query = $('searchInput').value.trim().toLowerCase();
    const status = $('statusFilter').value;
    const matches = patients.filter((p) => {
        const text = [p.first_name, p.middle_name, p.last_name, p.hospital_id, p.ward].join(' ').toLowerCase();
        return text.includes(query) && (!status || p.patient_status === status);
    });
    $('patientRows').innerHTML = matches.map((p) => {
        const name = [p.first_name, p.middle_name, p.last_name].filter(Boolean).join(' ');
        const initials = ((p.first_name[0] || '') + (p.last_name[0] || '')).toUpperCase();
        return '<tr><td><div class="table-user-cell"><div class="table-avatar ' + (avatarColor[p.patient_status] || 'gray') + '">' + esc(initials) + '</div><div><strong><a class="row-link" href="patient_profile.php?id=' + encodeURIComponent(p.patient_id) + '">' + esc(name) + '</a></strong><span>' + esc(p.hospital_id) + '</span></div></div></td>' +
        '<td>' + ageOf(p.date_of_birth) + ' yrs &bull; ' + esc(p.sex) + '</td><td>' + esc(p.blood_type) + '</td><td>' + esc(p.ward || '-') + '</td><td><span class="status-badge ' + (badgeColor[p.patient_status] || 'gray') + '">' + esc(p.patient_status) + '</span></td></tr>';
    }).join('');
    $('emptyState').hidden = matches.length > 0;
    $('emptyState').textContent = patients.length ? 'No patients match your search.' : 'No patients have been registered yet.';
    $('tableFooter').innerHTML = 'Showing <strong>' + matches.length + '</strong> of <strong>' + patients.length + '</strong> patients';
}

async function loadPatients() {
    $('patientRows').innerHTML = '<tr><td colspan="5">Loading patients...</td></tr>';
    try {
        const response = await fetch('get_patients.php', { credentials: 'same-origin' });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Unable to load patients.');
        patients = data.patients; renderPatients();
    } catch (error) {
        $('patientRows').innerHTML = ''; $('emptyState').hidden = false;
        $('emptyState').textContent = error.message; $('tableFooter').textContent = '';
    }
}
$('searchInput').addEventListener('input', renderPatients);
$('statusFilter').addEventListener('change', renderPatients);

function showView() {
    const name = location.hash === '#add' ? 'add' : 'patients';
    Object.entries(views).forEach(([key, el]) => { el.hidden = key !== name; });
    document.querySelectorAll('.menu-item').forEach((link) => link.classList.toggle('active', link.dataset.view === name));
}
window.addEventListener('hashchange', showView);
$('date_of_birth').max = new Date().toISOString().split('T')[0];

const phonePattern = /^[0-9+()\-\s]{7,25}$/;
const optionalPhone = (value) => value.trim() === '' || phonePattern.test(value.trim()) ? '' : 'Enter a valid phone number.';
const rules = {
    hospital_id: (value) => {
        const id = value.trim();
        if (!id) return 'Hospital ID is required.';
        if (!/^[A-Za-z0-9-]+$/.test(id)) return 'Use letters, numbers, and dashes only.';
        if (patients.some((p) => p.hospital_id.toLowerCase() === id.toLowerCase())) return 'This Hospital ID is already registered.';
        return '';
    },
    first_name: (value) => value.trim() ? '' : 'First name is required.',
    last_name: (value) => value.trim() ? '' : 'Last name is required.',
    date_of_birth: (value) => value && new Date(value + 'T00:00:00') > new Date() ? 'Date of birth cannot be in the future.' : '',
    contact_number: optionalPhone, emergency_number: optionalPhone
};
function validateField(name) {
    const input = form.elements[name]; const field = input.closest('.field'); const error = rules[name](input.value);
    field.classList.toggle('invalid', Boolean(error)); field.querySelector('.field-error').textContent = error; return !error;
}
Object.keys(rules).forEach((name) => {
    const input = form.elements[name]; input.addEventListener('blur', () => validateField(name));
    input.addEventListener('input', () => { if (input.closest('.field').classList.contains('invalid')) validateField(name); });
});
function showToast(message) { const toast = $('toast'); toast.textContent = message; toast.classList.add('show'); setTimeout(() => toast.classList.remove('show'), 4500); }

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const results = Object.keys(rules).map((name) => ({ name, valid: validateField(name) }));
    const firstInvalid = results.find((result) => !result.valid);
    if (firstInvalid) { form.elements[firstInvalid.name].focus(); return; }
    const button = form.querySelector('button[type="submit"]'); button.disabled = true; button.textContent = 'Saving...';
    try {
        const payload = Object.assign(Object.fromEntries(new FormData(form).entries()), window.collectClinicalData());
        const response = await fetch('add_patient.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken }, body: JSON.stringify(payload) });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Unable to save patient.');
        form.reset();
        document.querySelectorAll('.clinical-rows').forEach((el) => { el.innerHTML = ''; });
        window.initClinicalFields();
        Object.keys(rules).forEach((name) => { const field = form.elements[name].closest('.field'); field.classList.remove('invalid'); field.querySelector('.field-error').textContent = ''; });
        await loadPatients(); location.hash = '#patients'; showToast('Patient successfully saved to the database.');
    } catch (error) { showToast(error.message); }
    finally { button.disabled = false; button.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save patient'; }
});

showView();
loadPatients();