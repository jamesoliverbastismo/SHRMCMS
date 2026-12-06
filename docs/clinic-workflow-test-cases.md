# SHRCMS Clinic Workflow Test Cases

These are manual acceptance tests for a local or staging database. Use test accounts and
de-identified records only. Do not run destructive cases against production data.

The cases define expected behavior; they are not evidence that the partner school has
approved the workflow. Clinic personnel and the school privacy authority must confirm the
workflow, student-visible fields, and retention rules before production use.

## Preconditions

- Apply the current `shrcms.sql` schema to a disposable database.
- Create linked test accounts for Administrator, Staff, Student, and Teacher.
- Assign the test Teacher to one course/year and leave another course/year unassigned.
- Use distinct test student records for the assigned and unassigned course/year.
- Keep a database backup available before testing write and delete operations.

## Test cases

| ID | Area | Steps | Expected result |
| --- | --- | --- | --- |
| RBAC-01 | Administrator privacy | Sign in as Administrator and open Staff consultation, examination, referral, incident, inventory, and record-history routes directly. | Clinical pages and before/after record snapshots are denied or redirected. Admin reports contain aggregate information only, not individual consultation notes. |
| RBAC-02 | Staff clinical access | Sign in as Staff and open the clinic modules and a record's history link. | Staff can use the clinic modules and view the matching record history. History is limited to the selected record and shows actor, role, time, action, and available before/after data. |
| RBAC-03 | Teacher scope | Sign in as Teacher; attempt to review and confirm a pass for an assigned student and an unassigned student. Inspect the Teacher dashboard response. | Authorized actions succeed once. Unassigned or disallowed actions fail without exposing clinical notes or diagnosis details. |
| RBAC-04 | Student record scope | Sign in as Student A and inspect health records and certificate requests; attempt to change a URL or submitted ID to Student B. | Results remain filtered to Student A's linked student record; changing a client-supplied ID does not expose Student B's data. |
| EXAM-01 | Student examination view | As Staff, record a medical examination for Student A. Sign in as Student A and inspect the Medical Examinations section. | Only the implemented student-visible fields are shown: examination date, academic year, height, weight, temperature, and blood pressure. The new section does not expose assessment, findings, allergies, medications, medical history, or recommendations. |
| CONS-01 | Consultation accuracy | Create a consultation for a test student with a date, category/reported concern, factual notes, and staff name. Reopen the record. | The saved record matches the submitted test data and is associated with the selected student. |
| CONS-02 | Consultation history | Edit the test consultation, then open View History. | History contains the original and updated snapshots with the correct action and actor. If history storage fails, the consultation change is rolled back and an error is surfaced. |
| EXAM-02 | Examination history | Create, edit, and delete a disposable examination record; open its history after each action. | Create/update snapshots are available; delete history preserves the pre-delete snapshot. A failed history write prevents the associated change. |
| EXAM-03 | Blood type | As Staff, create and edit a medical examination with each supported blood-type option and with no blood type selected. Inspect the staff examination history. | A supported value or blank is saved and displayed in staff history; unsupported submitted values are rejected. Blood type remains hidden from the student Medical Examinations view. |
| PASS-01 | Clinic pass workflow | Staff issues a pass. An assigned Teacher reviews it and confirms return-to-class. Open the pass history as Staff. | The pass records the clinic and teacher actions with actor/time history. No medical clearance or fitness decision is implied. Unauthorized Teacher actions do not change the pass. |
| TIME-01 | Local time consistency | Open the clinic operations page and create a pass using the prefilled time. Compare the pass time with the creation/history time and the database session's `NOW()`. | PHP and the database use Asia/Manila time; newly entered local pass times are not shifted by eight hours. |
| REF-01 | Referral workflow | Staff creates a referral with destination, recorded reason, follow-up requirement, and due date; update follow-up status and remarks. | The referral and follow-up are saved, history is available, and reports reflect the recorded status. The system does not claim to verify external treatment. |
| INC-01 | Incident and first aid | Staff creates an incident with date/time, location, reported circumstances, first-aid actions, and referral flag; update follow-up status/outcome. | The incident and its follow-up are saved and represented in record history and reports. No unsupported diagnostic or predictive result appears. |
| INV-01 | Inventory accountability | Record stock-in and stock-out transactions for a test item. Attempt an issue greater than available stock; inspect low-stock and expiry indicators. | Valid transactions update quantities and remain traceable. Invalid stock-out does not create negative stock. Low-stock/expiry indicators match the stored item quantities and dates. |
| RPT-01 | Staff reporting | Generate reports for consultations, examinations, incidents, referrals, and inventory using a test date range. Compare results with the test records. | Report rows and aggregate counts correspond to matching database records and selected filters; no sample statistics are presented as live data. |
| RPT-02 | Administrator reporting | Generate Admin system reports using the same test data. | Admin sees permitted aggregate counts and system information, not confidential individual clinical notes. |
| AUD-01 | Audit and clinical history | Perform representative Staff and Teacher create/update/review/return actions. Inspect the staff record-history view and permitted audit views. | Actor, role, action, timestamp, and record reference match the performed action. History reads are restricted to Staff. |
| MIG-01 | Schema migration | Apply `shrcms.sql`, then load it again in a disposable database or verify the runtime ensure function against an existing table. | The additive `clinic_record_history` table is present and the migration/ensure operation does not remove existing data. |
| FLOW-01 | End-to-end clinic visit | Using test accounts, issue a clinic pass, document the clinic visit, record any applicable first aid/referral, update inventory only if a real test transaction is appropriate, then record return-to-class coordination and inspect reports/history. | The workflow is traceable across modules, permissions remain role-appropriate, and the system records information without diagnosing, prescribing, or making clinical-clearance decisions. |

## Approval and execution record

Record the tester, date, environment, result, and evidence for each case before release.
The partner clinic must confirm which workflows it actually uses and the school must
approve any student-visible health fields. Backup/restore schedules, retention periods,
and audit-log access/retention require a separate documented school policy decision.
