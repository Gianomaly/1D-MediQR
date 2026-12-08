(() => {
  const schemas = {
    allergies: [
      ['allergen','Allergen','text'], ['reaction','Reaction','text'],
      ['severity','Severity','select',['Unknown','Mild','Moderate','Severe']]
    ],
    medications: [
      ['name','Medication name','text'], ['dosage','Dosage','text'], ['frequency','Frequency','text']
    ],
    history: [
      ['condition','Condition','text'], ['description','Description','text'], ['date','Date','date']
    ],
    diagnoses: [
      ['diagnosis','Diagnosis','text'], ['notes','Notes','text'], ['date','Diagnosis date','date']
    ],
    labs: [
      ['test','Test name','text'], ['result','Result','text'], ['reference_range','Reference range','text'],
      ['remarks','Remarks','text'], ['date','Test date','date']
    ]
  };

  function addRow(section, values = {}) {
    const key = section.dataset.clinicalSection;
    const row = document.createElement('div');
    row.className = 'clinical-record-row';
    schemas[key].forEach(([name,label,type,options]) => {
      const wrap = document.createElement('label');
      wrap.className = 'clinical-input';
      const caption = document.createElement('span');
      caption.textContent = label;
      let input;
      if (type === 'select') {
        input = document.createElement('select');
        options.forEach(option => {
          const opt = document.createElement('option');
          opt.value = option; opt.textContent = option; input.appendChild(opt);
        });
      } else {
        input = document.createElement('input');
        input.type = type;
      }
      input.dataset.field = name;
      input.value = values[name] || '';
      wrap.append(caption, input);
      row.appendChild(wrap);
    });
    const remove = document.createElement('button');
    remove.type = 'button'; remove.className = 'remove-record';
    remove.textContent = 'Remove';
    remove.addEventListener('click', () => {
      row.remove();
      if (!section.querySelector('.clinical-record-row')) addRow(section);
    });
    row.appendChild(remove);
    section.querySelector('.clinical-rows').appendChild(row);
  }

  function init(root = document, initial = {}) {
    root.querySelectorAll('[data-clinical-section]').forEach(section => {
      const key = section.dataset.clinicalSection;
      const rows = Array.isArray(initial[key]) ? initial[key] : [];
      (rows.length ? rows : [{}]).forEach(values => addRow(section, values));
      section.querySelector('[data-add-record]').addEventListener('click', () => addRow(section));
    });
  }

  function collect() {
    const result = {};
    document.querySelectorAll('[data-clinical-section]').forEach(section => {
      const key = section.dataset.clinicalSection;
      result['clinical_' + key] = Array.from(section.querySelectorAll('.clinical-record-row')).map(row => {
        const item = {};
        row.querySelectorAll('[data-field]').forEach(input => item[input.dataset.field] = input.value.trim());
        return item;
      }).filter(item => Object.values(item).some(value => value !== ''));
    });
    return result;
  }

  window.initClinicalFields = init;
  window.collectClinicalData = collect;
})();