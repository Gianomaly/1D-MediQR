// Sample data for now. Once PHP is connected, this list will come from the `patients` table.
const patients = [
    { hospital_id: 'P-1024', first_name: 'Juan', middle_name: '', last_name: 'Dela Cruz', date_of_birth: '1981-03-12', sex: 'Male', blood_type: 'O+', ward: 'Ward 3A', patient_status: 'Admitted' },
    { hospital_id: 'P-1025', first_name: 'Maria', middle_name: '', last_name: 'Santos', date_of_birth: '1964-07-02', sex: 'Female', blood_type: 'A+', ward: 'ICU B', patient_status: 'Emergency' },
    { hospital_id: 'P-1028', first_name: 'Pedro', middle_name: '', last_name: 'Reyes', date_of_birth: '1988-01-20', sex: 'Male', blood_type: 'B+', ward: 'Ward 2B', patient_status: 'Outpatient' },
    { hospital_id: 'P-1031', first_name: 'Clara', middle_name: '', last_name: 'Lim', date_of_birth: '1975-09-15', sex: 'Female', blood_type: 'AB+', ward: 'Ward 1C', patient_status: 'Admitted' },
    { hospital_id: 'P-1012', first_name: 'Antonio', middle_name: '', last_name: 'Gomez', date_of_birth: '1997-05-30', sex: 'Male', blood_type: 'O-', ward: '', patient_status: 'Discharged' }
];

const badgeColor = { Admitted: 'orange', Emergency: 'red', Outpatient: 'green', Discharged: 'gray', Archived: 'gray' };
const avatarColor = { Admitted: 'blue', Emergency: 'red', Outpatient: 'green', Discharged: 'gray', Archived: 'gray' };

const $ = (id) => document.getElementById(id);
const views = { patients: $('view-patients'), add: $('view-add') };
const form = $('addPatientForm');

function esc(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function ageOf(dob) {
    if (!dob) return '-';
    const born = new Date(dob);
    const today = new Date();
    let age = today.getFullYear() - born.getFullYear();
    if (today < new Date(today.getFullYear(), born.getMonth(), born.getDate())) age--;
    return age;
}

// ---------- Patients list ----------
function renderPatients() {
    const query = $('searchInput').value.trim().toLowerCase();
    const status = $('statusFilter').value;

    const matches = patients.filter((p) => {
        const text = `${p.first_name} ${p.middle_name} ${p.last_name} ${p.hospital_id} ${p.ward}`.toLowerCase();
        return text.includes(query) && (status === '' || p.patient_status === status);
    });

    $('patientRows').innerHTML = matches.map((p) => {
        const name = [p.first_name, p.middle_name, p.last_name].filter(Boolean).join(' ');
        const initials = (p.first_name[0] + p.last_name[0]).toUpperCase();
        return `
            <tr>
                <td>
                    <div class="table-user-cell">
                        <div class="table-avatar ${avatarColor[p.patient_status]}">${esc(initials)}</div>
                        <div><strong><a class="row-link" href="record.html?id=${encodeURIComponent(p.hospital_id)}">${esc(name)}</a></strong><span>${esc(p.hospital_id)}</span></div>
                    </div>
                </td>
                <td>${ageOf(p.date_of_birth)} yrs &bull; ${esc(p.sex)}</td>
                <td>${esc(p.blood_type)}</td>
                <td>${esc(p.ward || '-')}</td>
                <td><span class="status-badge ${badgeColor[p.patient_status]}">${esc(p.patient_status)}</span></td>
            </tr>`;
    }).join('');

    $('emptyState').hidden = matches.length > 0;
    $('tableFooter').innerHTML = `Showing <strong>${matches.length}</strong> of <strong>${patients.length}</strong> patients`;
}

$('searchInput').addEventListener('input', renderPatients);
$('statusFilter').addEventListener('change', renderPatients);

// ---------- Navigation (#patients, #add) ----------
function showView() {
    const name = location.hash === '#add' ? 'add' : 'patients';
    Object.entries(views).forEach(([key, el]) => { el.hidden = key !== name; });
    document.querySelectorAll('.menu-item').forEach((link) => {
        link.classList.toggle('active', link.dataset.view === name);
    });
}

window.addEventListener('hashchange', showView);

// ---------- Add patient form ----------
$('date_of_birth').max = new Date().toISOString().split('T')[0];

const phonePattern = /^[0-9+()\-\s]{7,25}$/;
const optionalPhone = (value) =>
    value.trim() === '' || phonePattern.test(value.trim()) ? '' : 'Enter a valid phone number.';

const rules = {
    hospital_id: (value) => {
        const id = value.trim();
        if (id === '') return 'Hospital ID is required.';
        if (!/^[A-Za-z0-9-]+$/.test(id)) return 'Use letters, numbers, and dashes only.';
        if (patients.some((p) => p.hospital_id.toLowerCase() === id.toLowerCase())) return 'This Hospital ID is already registered.';
        return '';
    },
    first_name: (value) => (value.trim() === '' ? 'First name is required.' : ''),
    last_name: (value) => (value.trim() === '' ? 'Last name is required.' : ''),
    date_of_birth: (value) => (value && new Date(value) > new Date() ? 'Date of birth cannot be in the future.' : ''),
    contact_number: optionalPhone,
    emergency_number: optionalPhone
};

function validateField(name) {
    const input = form.elements[name];
    const field = input.closest('.field');
    const error = rules[name](input.value);
    field.classList.toggle('invalid', error !== '');
    field.querySelector('.field-error').textContent = error;
    return error === '';
}

Object.keys(rules).forEach((name) => {
    const input = form.elements[name];
    input.addEventListener('blur', () => validateField(name));
    input.addEventListener('input', () => {
        if (input.closest('.field').classList.contains('invalid')) validateField(name);
    });
});

function showToast(message) {
    const toast = $('toast');
    toast.textContent = message;
    toast.classList.add('show');
    setTimeout(() => toast.classList.remove('show'), 4500);
}

form.addEventListener('submit', (event) => {
    event.preventDefault();

    const results = Object.keys(rules).map((name) => ({ name, valid: validateField(name) }));
    const firstInvalid = results.find((result) => !result.valid);
    if (firstInvalid) {
        form.elements[firstInvalid.name].focus();
        return;
    }

    const patient = Object.fromEntries(new FormData(form).entries());
    patient.hospital_id = patient.hospital_id.trim();

    // TODO: send `patient` to add_patient.php (fetch POST). The handler should insert into
    // `patients`, then create a random token in `patient_qr_codes`.
    // Until then the patient is only added to the sample list below and disappears on refresh.
    patients.unshift(patient);

    form.reset();
    renderPatients();
    location.hash = '#patients';
    showToast('Patient added to the sample list. Saving to the database needs add_patient.php.');
});

showView();
renderPatients();