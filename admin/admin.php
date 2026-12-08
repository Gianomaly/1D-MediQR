<?php
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
    <title>MediQR - Admin</title>
    <link rel="stylesheet" href="admin.css">
    <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>

<div class="admin-app-container">

    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img">
            <div class="brand-title">
                <h2>MediQR</h2>
                <span>Admin Portal</span>
            </div>
        </div>

        <nav class="sidebar-menu">
            <a href="#patients" class="menu-item" data-view="patients">
                <i class="fa-solid fa-users"></i><span>Patients</span>
            </a>
            <a href="#add" class="menu-item" data-view="add">
                <i class="fa-solid fa-user-plus"></i><span>Add Patient</span>
            </a>
            <a href="staff_management.php" class="menu-item">
                <i class="fa-solid fa-user-shield"></i><span>Staff Management</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="admin-user-profile">
                <div class="admin-avatar"><i class="fa-solid fa-user"></i></div>
                <div class="admin-info">
                    <strong><?= htmlspecialchars($_SESSION['staff_name'] ?: $_SESSION['username'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <span>Administrator</span>
                </div>
            </div>
            <a href="../logout.php" class="logout-btn" title="Log out" aria-label="Log out">
                <i class="fa-solid fa-right-from-bracket"></i>
            </a>
        </div>
    </aside>

    <main class="main-content">
        <div class="workspace">

            <!-- ===== Patients list ===== -->
            <section id="view-patients">
                <div class="page-title-row">
                    <div>
                        <h1>Patients</h1>
                        <p>Search and review registered patients</p>
                    </div>
                    <a href="#add" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Add patient</a>
                </div>

                <div class="card-container">
                    <div class="card-header">
                        <div class="search-container">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" placeholder="Search by name, ID, or ward...">
                        </div>
                        <div class="search-filter">
                            <i class="fa-solid fa-filter"></i>
                            <select id="statusFilter" aria-label="Filter by status">
                                <option value="">All statuses</option>
                                <option>Outpatient</option>
                                <option>Admitted</option>
                                <option>Emergency</option>
                                <option>Discharged</option>
                                <option>Archived</option>
                            </select>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Patient</th>
                                    <th>Age / Sex</th>
                                    <th>Blood type</th>
                                    <th>Ward</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="patientRows"></tbody>
                        </table>
                        <p class="empty-state" id="emptyState" hidden>No patients match your search.</p>
                    </div>

                    <div class="table-footer" id="tableFooter"></div>
                </div>
            </section>

            <!-- ===== Add patient ===== -->
            <section id="view-add" hidden>
                <div class="page-title-row">
                    <div>
                        <h1>Add Patient</h1>
                        <p>Register a new patient record</p>
                    </div>
                </div>

                <!-- TODO: add_patient.php will receive this form and insert into the patients table -->
                <form id="addPatientForm" class="card-container patient-form" action="add_patient.php" method="post" novalidate>

                    <div class="form-section">
                        <h3 class="section-title">Identification</h3>
                        <div class="form-grid">
                            <div class="field">
                                <label for="hospital_id">Hospital ID <span class="req">*</span></label>
                                <input type="text" id="hospital_id" name="hospital_id" maxlength="50" placeholder="e.g. P-1032" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                        </div>
                        <div class="form-grid cols-3">
                            <div class="field">
                                <label for="first_name">First name <span class="req">*</span></label>
                                <input type="text" id="first_name" name="first_name" maxlength="100" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="middle_name">Middle name</label>
                                <input type="text" id="middle_name" name="middle_name" maxlength="100" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="last_name">Last name <span class="req">*</span></label>
                                <input type="text" id="last_name" name="last_name" maxlength="100" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="section-title">Personal details</h3>
                        <div class="form-grid cols-3">
                            <div class="field">
                                <label for="date_of_birth">Date of birth</label>
                                <input type="date" id="date_of_birth" name="date_of_birth">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="sex">Sex</label>
                                <select id="sex" name="sex">
                                    <option selected>Unknown</option>
                                    <option>Male</option>
                                    <option>Female</option>
                                    <option>Other</option>
                                </select>
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="blood_type">Blood type</label>
                                <select id="blood_type" name="blood_type">
                                    <option selected>Unknown</option>
                                    <option>A+</option><option>A-</option>
                                    <option>B+</option><option>B-</option>
                                    <option>AB+</option><option>AB-</option>
                                    <option>O+</option><option>O-</option>
                                </select>
                                <span class="field-error"></span>
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="contact_number">Contact number</label>
                                <input type="tel" id="contact_number" name="contact_number" maxlength="25" placeholder="e.g. 0917 123 4567">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="address">Address</label>
                                <input type="text" id="address" name="address">
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="section-title">Emergency contact</h3>
                        <div class="form-grid">
                            <div class="field">
                                <label for="emergency_contact">Contact name</label>
                                <input type="text" id="emergency_contact" name="emergency_contact" maxlength="150" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="emergency_number">Contact number</label>
                                <input type="tel" id="emergency_number" name="emergency_number" maxlength="25">
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="section-title">Admission</h3>
                        <div class="form-grid">
                            <div class="field">
                                <label for="ward">Ward</label>
                                <input type="text" id="ward" name="ward" maxlength="100" placeholder="e.g. Ward 3A">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="patient_status">Status</label>
                                <select id="patient_status" name="patient_status">
                                    <option selected>Outpatient</option>
                                    <option>Admitted</option>
                                    <option>Emergency</option>
                                    <option>Discharged</option>
                                    <option>Archived</option>
                                </select>
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>


                    <div class="form-section">
                        <h3 class="section-title">Clinical Information</h3>
                        <p style="margin:0 0 16px;color:#718096;font-size:13px">Optional. Add one record per line using the formats shown. Leave a section blank if information is not available.</p>
                        <div class="field" style="margin-bottom:18px">
                            <label for="clinical_allergies">Allergies</label>
                            <textarea id="clinical_allergies" name="clinical_allergies" rows="3" style="width:100%;box-sizing:border-box;padding:12px;border:1px solid #d8e0e9;border-radius:8px;font:inherit" placeholder="Allergen | Reaction | Severity&#10;Example: Penicillin | Skin rash | Moderate"></textarea>
                            <small>Format: Allergen | Reaction | Severity (Mild, Moderate, Severe, or Unknown)</small>
                        </div>
                        <div class="field" style="margin-bottom:18px">
                            <label for="clinical_medications">Current medications</label>
                            <textarea id="clinical_medications" name="clinical_medications" rows="3" style="width:100%;box-sizing:border-box;padding:12px;border:1px solid #d8e0e9;border-radius:8px;font:inherit" placeholder="Medication | Dosage | Frequency&#10;Example: Paracetamol | 500 mg | Every 6 hours as needed"></textarea>
                            <small>Format: Medication name | Dosage | Frequency</small>
                        </div>
                        <div class="field" style="margin-bottom:18px">
                            <label for="clinical_history">Medical history</label>
                            <textarea id="clinical_history" name="clinical_history" rows="3" style="width:100%;box-sizing:border-box;padding:12px;border:1px solid #d8e0e9;border-radius:8px;font:inherit" placeholder="Condition | Description | Date (YYYY-MM-DD)&#10;Example: Asthma | Diagnosed during childhood | 2015-06-10"></textarea>
                            <small>Format: Condition | Description | Date (YYYY-MM-DD, optional)</small>
                        </div>
                        <div class="field" style="margin-bottom:18px">
                            <label for="clinical_diagnoses">Diagnosis</label>
                            <textarea id="clinical_diagnoses" name="clinical_diagnoses" rows="3" style="width:100%;box-sizing:border-box;padding:12px;border:1px solid #d8e0e9;border-radius:8px;font:inherit" placeholder="Diagnosis | Notes | Date (YYYY-MM-DD)&#10;Example: Acute bronchitis | For monitoring | 2026-12-08"></textarea>
                            <small>Format: Diagnosis | Notes | Date (YYYY-MM-DD, optional)</small>
                        </div>
                        <div class="field">
                            <label for="clinical_labs">Laboratory results</label>
                            <textarea id="clinical_labs" name="clinical_labs" rows="3" style="width:100%;box-sizing:border-box;padding:12px;border:1px solid #d8e0e9;border-radius:8px;font:inherit" placeholder="Test | Result | Reference range | Remarks | Date (YYYY-MM-DD)&#10;Example: Hemoglobin | 14 g/dL | 12-16 g/dL | Within range | 2026-12-08"></textarea>
                            <small>Format: Test | Result | Reference range | Remarks | Date (YYYY-MM-DD, optional)</small>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="#patients" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save patient</button>
                    </div>
                </form>
            </section>

        </div>
    </main>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script src="admin.js"></script>
</body>
</html>