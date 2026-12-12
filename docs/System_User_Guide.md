# MediQR System User Guide (Draft)

**Document status:** Draft for project-team completion  
**System:** MediQR  
**Deployment:** https://mediqr.great-site.net

> Before submitting this as the final user manual, replace each screenshot placeholder with a clear screenshot from the current deployed build. Use fictional demo data only. Hide passwords, API keys, personal information, and real patient records.

## 1. System overview

MediQR is an academic patient-information system prototype. Authorized healthcare staff can access patient records, while administrators have additional tools for managing patients, staff accounts, notifications, and system activity. Patient QR codes are intended to resolve to records through a server-side authorization check.

## 2. Accessing MediQR

1. Open the deployed MediQR HTTPS address in a supported browser.
2. Navigate to the sign-in page.
3. Enter the assigned employee ID or username and password.
4. Select the sign-in button.
5. If access is denied, verify the credentials and account status with the system administrator.

**Screenshot required:** Sign-in page and successful sign-in result.  
[INSERT SCREENSHOT: Login page]

## 3. Staff dashboard

1. Sign in using an active staff account.
2. Review the dashboard summary and navigation.
3. Use the navigation links to open the patient directory, QR scanner, alerts, and staff profile.
4. Sign out when finished, especially on a shared device.

**Screenshot required:** Staff dashboard with fictional/demo data.  
[INSERT SCREENSHOT: Staff dashboard]

## 4. Patient directory

1. Open the Patients page from the navigation.
2. Review the patient list and status information.
3. Use available search or filtering controls to locate a fictional demo patient.
4. Select a patient to open the patient profile.

**Screenshot required:** Patient directory and a search/filter example.  
[INSERT SCREENSHOT: Patient directory]

## 5. Administrator patient management

Only an account with the Administrator role should perform administrative patient actions.

### 5.1 Add a patient (Create)

1. Sign in with an active Administrator account.
2. Open the administrator patient-management area.
3. Select Add Patient.
4. Enter the required demographic and hospital-registration fields using fictional data.
5. Submit the form.
6. Confirm that the new patient appears in the patient list.

**Screenshot required:** Add-patient form and successful creation/list result.  
[INSERT SCREENSHOT: Create patient]

### 5.2 View a patient (Read)

1. Locate the patient in the directory or administrator patient list.
2. Open the patient record.
3. Review demographic information and the available clinical sections.

**Screenshot required:** Patient profile with fictional information.  
[INSERT SCREENSHOT: Read patient]

### 5.3 Update a patient (Update)

1. Open the patient's record from the administrator area.
2. Select the edit/update action.
3. Change a safe demo field, such as ward or contact placeholder.
4. Save the changes.
5. Reopen or refresh the record and verify the updated value.

**Screenshot required:** Edit form and saved result.  
[INSERT SCREENSHOT: Update patient]

### 5.4 Archive a patient (Delete/Archive)

MediQR's patient removal workflow is an archive/soft-delete action. It changes the patient's status to Archived and retains the record rather than permanently deleting it.

1. Locate the fictional demo patient.
2. Select Archive.
3. Review the confirmation prompt.
4. Confirm the action.
5. Verify that the patient no longer appears among active patient records and is marked Archived where archived records are shown.

**Screenshot required:** Archive confirmation and post-archive result.  
[INSERT SCREENSHOT: Archive patient]

## 6. Patient QR scanning

1. Sign in with an active staff account that is permitted to access patient information.
2. Open the QR Scanner page.
3. Allow camera access when the browser asks.
4. Scan a MediQR patient QR code created for a fictional demo record.
5. Confirm that the correct authorized patient profile is displayed.
6. If the scan is denied or the QR code is invalid/revoked, follow the on-screen message and contact the administrator if necessary.

Do not encode medical details directly in QR images or use real patient QR codes in public demonstrations.

**Screenshot required:** QR scanner ready state and successful demo scan result.  
[INSERT SCREENSHOT: QR scanner]

## 7. Clinical information

From an authorized patient profile, review the available sections:

- Allergies
- Current medications
- Medical history
- Diagnoses
- Laboratory results

Clinical information must be accurate and entered only by authorized personnel. This guide uses fictional records for demonstration.

**Screenshot required:** Each clinical section populated with fictional sample information.  
[INSERT SCREENSHOT: Clinical record sections]

## 8. Alerts and notifications

1. Open Alerts/Notifications from the navigation.
2. Review unread and existing notifications.
3. Open a notification to review its details.
4. Use the available mark-as-read or delete controls as appropriate.
5. Administrators may also review relevant activity/security notifications.

**Screenshot required:** Alerts list, notification detail, and a notification action.  
[INSERT SCREENSHOT: Notifications]

## 9. Staff accounts and profile

Depending on assigned role and permissions:

1. Open Staff Management to review or manage staff accounts (Administrator only).
2. Open Staff Profile to review personal account details.
3. Use the profile update or password-change controls where available.
4. Do not share passwords. Use a unique password and sign out on shared devices.

**Screenshot required:** Staff management and staff profile.  
[INSERT SCREENSHOT: Staff management]  
[INSERT SCREENSHOT: Staff profile]

## 10. Password recovery

1. Open the password recovery page from the sign-in screen.
2. Enter the employee ID and registered email address requested by the form.
3. Submit the request.
4. Check the registered email inbox and spam folder.
5. Open the valid reset link and set a new password that meets the displayed requirements.
6. Return to sign-in and test the new password.

The email service must be correctly configured by the project administrator for this feature to work.

**Screenshot required:** Recovery request form and new-password page.  
[INSERT SCREENSHOT: Password recovery]

## 11. Biometric/passkey sign-in

Passkey availability depends on successful WebAuthn server configuration, HTTPS, browser/device support, and prior credential registration.

1. Sign in using the normal account credentials.
2. Open the staff profile or biometric settings.
3. Start passkey registration and follow the browser/device prompt.
4. Complete the device's passkey verification.
5. Sign out and test passkey sign-in from the supported biometric login page.

If no device prompt appears or registration fails, use password sign-in and report the issue to the administrator.

**Screenshot required:** Passkey registration prompt/result and passkey sign-in result.  
[INSERT SCREENSHOT: Passkey registration]  
[INSERT SCREENSHOT: Passkey login]

## 12. Sign out and session safety

1. Use the system's Logout control when finished.
2. Close the browser tab on shared devices.
3. Do not leave patient records visible to unauthorized people.
4. MediQR includes an inactivity timeout in its session handling; users should still sign out manually.

**Screenshot required:** Logout action or return to sign-in page.  
[INSERT SCREENSHOT: Logout]

## 13. Troubleshooting

| Issue | Suggested action |
|---|---|
| Cannot sign in | Check username/employee ID, password, account status, and ask an administrator for help. |
| Page says database configuration is missing | Administrator must verify the private config.php file on the server. |
| Database connection error | Administrator should verify database hostname, database name, username, password, and host availability. |
| Patient list is empty | Confirm that demo patient records have been created in the selected database. |
| QR scan does not work | Check camera permission, HTTPS, QR validity, account status, and staff authorization. |
| Password reset email not received | Check spam and verify that the transactional email settings are configured. |
| Passkey prompt does not appear | Confirm HTTPS, supported browser/device, installed WebAuthn dependencies, and registered passkey. |

## 14. Final screenshot and PDF checklist

Capture screenshots from the current deployed version. Add captions and blur/redact any sensitive information.

- [ ] Login
- [ ] Staff dashboard
- [ ] Administrator dashboard
- [ ] Patient directory
- [ ] Add patient form and successful result
- [ ] View patient profile
- [ ] Edit patient form and successful result
- [ ] Archive confirmation and archived result
- [ ] QR scanner and successful demo lookup
- [ ] Allergies
- [ ] Medications
- [ ] Medical history
- [ ] Diagnoses
- [ ] Laboratory results
- [ ] Alerts/notifications
- [ ] Staff management
- [ ] Staff profile
- [ ] Password recovery
- [ ] Passkey registration and sign-in (only if verified)
- [ ] Logout

After inserting the screenshots, export this document as System_User_Guide.pdf and review every page for readability and completeness.
