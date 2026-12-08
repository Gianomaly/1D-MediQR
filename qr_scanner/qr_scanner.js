document.addEventListener('DOMContentLoaded', () => {
    const scanButton = document.querySelector('.scan-btn');
    const reader = document.getElementById('qr-reader');
    const statusBox = document.getElementById('scan-status');
    const resultCard = document.getElementById('patient-result');
    const scannerHint = document.getElementById('scanner-hint');
    let scanner = null;
    let scanning = false;

    function showStatus(message, type = 'info') {
        statusBox.textContent = message;
        statusBox.className = 'scan-status ' + type;
        statusBox.hidden = false;
    }

    function addDetail(container, label, value) {
        const row = document.createElement('div');
        row.className = 'patient-detail-row';

        const title = document.createElement('span');
        title.className = 'detail-label';
        title.textContent = label;

        const text = document.createElement('strong');
        text.className = 'detail-value';
        text.textContent = value || 'Not provided';

        row.append(title, text);
        container.appendChild(row);
    }

    function displayPatient(patient) {
        resultCard.replaceChildren();

        const heading = document.createElement('h2');
        heading.textContent = 'Patient Record';
        resultCard.appendChild(heading);

        const name = document.createElement('div');
        name.className = 'patient-name';
        name.textContent = patient.full_name || 'Patient';
        resultCard.appendChild(name);

        const details = document.createElement('div');
        details.className = 'patient-details';
        addDetail(details, 'Hospital ID', patient.hospital_id);
        addDetail(details, 'Date of Birth', patient.date_of_birth);
        addDetail(details, 'Sex', patient.sex);
        addDetail(details, 'Blood Type', patient.blood_type);
        addDetail(details, 'Patient Status', patient.patient_status);
        addDetail(details, 'Ward', patient.ward);
        addDetail(details, 'Contact Number', patient.contact_number);
        addDetail(details, 'Address', patient.address);
        addDetail(details, 'Emergency Contact', patient.emergency_contact);
        addDetail(details, 'Emergency Number', patient.emergency_number);
        resultCard.appendChild(details);


        function addClinicalSection(title, iconClass, rows, renderRow) {
            const section = document.createElement('details');
            section.className = 'clinical-section';
            section.open = false;

            const summary = document.createElement('summary');
            const titleWrap = document.createElement('span');
            const icon = document.createElement('i');
            icon.className = iconClass;
            const titleText = document.createElement('span');
            titleText.textContent = title;
            titleWrap.append(icon, titleText);

            const count = document.createElement('span');
            count.className = 'clinical-count';
            count.textContent = String(rows.length);
            summary.append(titleWrap, count);
            section.appendChild(summary);

            const content = document.createElement('div');
            content.className = 'clinical-section-content';
            if (!rows.length) {
                const empty = document.createElement('p');
                empty.className = 'clinical-empty';
                empty.textContent = 'No records available.';
                content.appendChild(empty);
            } else {
                rows.forEach(row => {
                    const item = document.createElement('article');
                    item.className = 'clinical-item';
                    renderRow(item, row);
                    content.appendChild(item);
                });
            }
            section.appendChild(content);
            resultCard.appendChild(section);
        }

        function addClinicalText(item, label, value) {
            const line = document.createElement('p');
            const strong = document.createElement('strong');
            strong.textContent = label + ': ';
            const span = document.createElement('span');
            span.textContent = value || 'Not provided';
            line.append(strong, span);
            item.appendChild(line);
        }

        const clinical = patient.clinical || {};
        addClinicalSection('Allergies', 'fa-solid fa-triangle-exclamation', clinical.allergies || [], (item, row) => {
            const heading = document.createElement('h4'); heading.textContent = row.allergy_name || 'Allergy'; item.appendChild(heading);
            addClinicalText(item, 'Reaction', row.reaction); addClinicalText(item, 'Severity', row.severity);
        });
        addClinicalSection('Current Medications', 'fa-solid fa-pills', clinical.medications || [], (item, row) => {
            const heading = document.createElement('h4'); heading.textContent = row.medication_name || 'Medication'; item.appendChild(heading);
            addClinicalText(item, 'Dosage', row.dosage); addClinicalText(item, 'Frequency', row.frequency); addClinicalText(item, 'Status', row.medication_status);
        });
        addClinicalSection('Medical History', 'fa-solid fa-clock-rotate-left', clinical.history || [], (item, row) => {
            const heading = document.createElement('h4'); heading.textContent = row.condition_name || 'Medical condition'; item.appendChild(heading);
            addClinicalText(item, 'Description', row.description); addClinicalText(item, 'Date', row.diagnosis_date);
        });
        addClinicalSection('Diagnoses', 'fa-solid fa-stethoscope', clinical.diagnoses || [], (item, row) => {
            const heading = document.createElement('h4'); heading.textContent = row.diagnosis || 'Diagnosis'; item.appendChild(heading);
            addClinicalText(item, 'Notes', row.prognosis); addClinicalText(item, 'Date', row.diagnosis_date); addClinicalText(item, 'Status', row.status);
        });
        addClinicalSection('Laboratory Results', 'fa-solid fa-flask', clinical.labs || [], (item, row) => {
            const heading = document.createElement('h4'); heading.textContent = row.test_name || 'Laboratory test'; item.appendChild(heading);
            addClinicalText(item, 'Result', row.result); addClinicalText(item, 'Reference range', row.reference_range);
            addClinicalText(item, 'Remarks', row.remarks); addClinicalText(item, 'Date', row.test_date);
        });

        const note = document.createElement('p');
        note.className = 'privacy-note';
        note.textContent = 'Patient information is confidential. Only use or share it as permitted by your hospital duties.';
        resultCard.appendChild(note);

        resultCard.hidden = false;
        resultCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function stopScanner() {
        if (scanner && scanning) {
            try {
                await scanner.stop();
                scanner.clear();
            } catch (error) {
                console.warn('Scanner stop issue:', error);
            }
        }
        scanning = false;
        scanButton.innerHTML = '<i class="fa-solid fa-expand"></i> Scan Another QR';
    }

    async function handleScan(decodedText) {
        if (!scanning) return;
        await stopScanner();
        showStatus('QR code detected. Verifying access...', 'info');

        try {
            const response = await fetch('lookup_patient.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ qr_data: decodedText })
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                resultCard.hidden = true;
                showStatus(data.message || 'Unable to retrieve this patient record.', 'error');
                return;
            }

            showStatus('Patient record retrieved successfully.', 'success');
            displayPatient(data.patient);
        } catch (error) {
            console.error(error);
            showStatus('Could not connect to MediQR. Check your internet connection and try again.', 'error');
        }
    }

    async function startScanner() {
        resultCard.hidden = true;
        statusBox.hidden = true;

        if (!window.Html5Qrcode) {
            showStatus('The QR scanner library could not load. Check your internet connection and refresh the page.', 'error');
            return;
        }

        try {
            scanner = new Html5Qrcode('qr-reader');
            scanning = true;
            scanButton.disabled = true;
            scanButton.textContent = 'Starting camera...';

            await scanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 230, height: 230 }, aspectRatio: 1.0 },
                handleScan,
                () => {}
            );

            scannerHint.textContent = 'Camera is active. Place the patient QR code inside the frame.';
            scanButton.disabled = false;
            scanButton.innerHTML = '<i class="fa-solid fa-camera"></i> Camera Active';
            scanButton.classList.add('active');
        } catch (error) {
            scanning = false;
            scanButton.disabled = false;
            scanButton.innerHTML = '<i class="fa-solid fa-expand"></i> Try Again';
            showStatus('Unable to start the camera. Allow camera permission and make sure this page is opened over HTTPS.', 'error');
            console.error('Camera error:', error);
        }
    }

    scanButton.addEventListener('click', () => {
        if (scanning) return;
        startScanner();
    });
});
