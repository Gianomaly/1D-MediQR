// Frontend demonstration data only. Replace this object with records returned
// by an authenticated PHP API when the MySQL backend is connected.
const demoPatients = {
  "P-1024": {name:"Juan Dela Cruz",age:45,sex:"Male",bloodType:"O+",ward:"3A",admissionDate:"September 7, 2026",attending:"Dr. Ana Reyes",status:"Admitted",allergyCount:"3 found",medicationCount:"4 active",labDate:"Sep 8–9, 2026"},
  "P-1025": {name:"Maria Santos",age:62,sex:"Female",bloodType:"Not recorded",ward:"ICU B",admissionDate:"Not available",attending:"Not available",status:"Critical",allergyCount:"View records",medicationCount:"View records",labDate:"View records"},
  "P-1028": {name:"Pedro Reyes",age:38,sex:"Male",bloodType:"Not recorded",ward:"2B",admissionDate:"Not available",attending:"Not available",status:"Stable",allergyCount:"View records",medicationCount:"View records",labDate:"View records"},
  "P-1031": {name:"Clara Lim",age:51,sex:"Female",bloodType:"Not recorded",ward:"1C",admissionDate:"Not available",attending:"Not available",status:"Admitted",allergyCount:"View records",medicationCount:"View records",labDate:"View records"},
  "P-1012": {name:"Antonio Gomez",age:29,sex:"Male",bloodType:"Not recorded",ward:"Outpatient",admissionDate:"Not available",attending:"Not available",status:"Discharged",allergyCount:"View records",medicationCount:"View records",labDate:"View records"}
};
const params=new URLSearchParams(window.location.search);
const patientId=params.get("patient_id")||"P-1024";
const patient=demoPatients[patientId];
const setText=(id,value)=>{const el=document.getElementById(id);if(el)el.textContent=value;};
if(!patient){
 document.querySelector(".profile-scroll-content").innerHTML=`<section class="patient-bio-card"><div class="patient-bio-info"><h2>Patient not found</h2><p>No demo patient matches ID: ${patientId}</p><a href="../patients/patients.html">Return to patient directory</a></div></section>`;
}else{
 document.title="MediQR - "+patient.name;
 setText("patientName",patient.name);setText("patientId",patientId);setText("patientAge",patient.age);
 setText("patientSex",patient.sex);setText("patientBloodType",patient.bloodType);setText("patientWard",patient.ward);
 setText("admissionDate",patient.admissionDate);setText("attendingDoctor",patient.attending);
 setText("patientStatus",patient.status);setText("allergyCount",patient.allergyCount);
 setText("medicationCount",patient.medicationCount);setText("labDate",patient.labDate);
 document.querySelectorAll("[data-detail]").forEach(link=>{const target=new URL(link.getAttribute("href"),window.location.href);target.searchParams.set("patient_id",patientId);link.href=target.pathname+target.search;});
}