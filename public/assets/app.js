'use strict';
const navButton=document.querySelector('[data-nav-toggle]');
navButton?.addEventListener('click',()=>{const open=document.getElementById('main-nav').classList.toggle('is-open');navButton.setAttribute('aria-expanded',String(open));});
document.querySelectorAll('[data-dismiss]').forEach(button=>button.addEventListener('click',()=>button.closest('.alert').remove()));
document.querySelectorAll('[data-toggle]').forEach(button=>button.addEventListener('click',()=>{const target=document.getElementById(button.dataset.toggle);target.hidden=!target.hidden;button.setAttribute('aria-expanded',String(!target.hidden));}));
document.querySelectorAll('[data-print]').forEach(button=>button.addEventListener('click',()=>window.print()));
const dialog=document.getElementById('confirm-dialog');let pendingForm=null;
document.querySelectorAll('form[data-confirm]').forEach(form=>form.addEventListener('submit',event=>{event.preventDefault();pendingForm=form;dialog.returnValue='cancel';dialog.showModal();}));
dialog?.addEventListener('close',()=>{if(dialog.returnValue==='confirm' && pendingForm && !pendingForm.dataset.submitting){pendingForm.dataset.submitting='true';pendingForm.submit();}pendingForm=null;});
document.addEventListener('click',event=>{document.querySelectorAll('.nav-dropdown[open]').forEach(menu=>{if(!menu.contains(event.target))menu.removeAttribute('open');});});
document.addEventListener('keydown',event=>{if(event.key==='Escape')document.querySelectorAll('.nav-dropdown[open]').forEach(menu=>menu.removeAttribute('open'));});

// Preserve the clicked action while preventing a second POST from rapid clicks.
document.addEventListener('submit', event => {
  const form=event.target;
  if (!(form instanceof HTMLFormElement) || form.method.toLowerCase()!=='post' || form.hasAttribute('data-confirm') || event.defaultPrevented) return;
  if (form.dataset.submitting) {event.preventDefault();return;}
  const submitter=event.submitter;
  if (submitter?.name) {
    const action=document.createElement('input');
    action.type='hidden';action.name=submitter.name;action.value=submitter.value;action.dataset.submitAction='true';
    form.append(action);
  }
  form.dataset.submitting='true';form.setAttribute('aria-busy','true');
  form.querySelectorAll('button:not([type]),button[type="submit"],input[type="submit"]').forEach(button => {
    if (!button.disabled) {button.dataset.disabledBySubmit='true';button.disabled=true;}
  });
});
window.addEventListener('pageshow', () => {
  document.querySelectorAll('form[data-submitting]').forEach(form => {
    delete form.dataset.submitting;form.removeAttribute('aria-busy');
    form.querySelectorAll('[data-disabled-by-submit]').forEach(button => {button.disabled=false;delete button.dataset.disabledBySubmit;});
    form.querySelectorAll('[data-submit-action]').forEach(input => input.remove());
  });
});

// Planner preferences: no browser storage of academic data; the server owns saved preferences.
document.querySelectorAll('[data-planner-form]').forEach(form => {
  const count = form.querySelector('[data-elective-count]');
  const update = () => {
    const selected = [...form.querySelectorAll('[data-elective-sks]:checked:not(:disabled)')];
    if (count) count.textContent = `${selected.length} dipilih · ${selected.reduce((sum, el) => sum + Number(el.dataset.electiveSks), 0)} SKS`;
  };
  form.addEventListener('change', update);
  update();
});

document.querySelectorAll('[data-open-catalog]').forEach(link => link.addEventListener('click', () => {
  const catalog = document.getElementById('curriculum-catalog');
  if (catalog instanceof HTMLDetailsElement) catalog.open = true;
}));
if (window.location.hash === '#curriculum-catalog') {
  const catalog = document.getElementById('curriculum-catalog');
  if (catalog instanceof HTMLDetailsElement) catalog.open = true;
}
document.querySelectorAll('[data-catalog]').forEach(root => {
  const search = root.querySelector('[data-catalog-search]');
  const semester = root.querySelector('[data-catalog-semester]');
  const kind = root.querySelector('[data-catalog-kind]');
  const rows = [...root.querySelectorAll('[data-catalog-row]')];
  const update = () => {
    const query = (search?.value || '').trim().toLocaleLowerCase('id');
    let count = 0;
    rows.forEach(row => {
      const match = row.dataset.search.includes(query) && (!semester.value || row.dataset.semester === semester.value) && (!kind.value || row.dataset.kind === kind.value);
      row.hidden = !match;
      if (match) count++;
    });
    root.querySelector('[data-catalog-count]').textContent = `${count} dari ${rows.length} entri ditampilkan`;
    root.querySelector('[data-catalog-empty]').hidden = count > 0;
  };
  search?.addEventListener('input', update);
  semester?.addEventListener('change', update);
  kind?.addEventListener('change', update);
  root.querySelector('[data-catalog-reset]')?.addEventListener('click', () => {
    search.value = ''; semester.value = ''; kind.value = ''; update(); search.focus();
  });
});

// Client feedback improves usability; all checks are repeated authoritatively on the server.
document.querySelectorAll('form[data-krs-limit]').forEach(form => {
  const counter = document.getElementById('sks-counter');
  const feedback = form.querySelector('[data-krs-feedback]');
  const boxes = [...form.querySelectorAll('input[data-sks]')];
  const update = () => {
    const selected = boxes.filter(el => el.checked);
    const total = selected.reduce((sum, el) => sum + Number(el.dataset.sks), 0);
    const limit = Number(form.dataset.krsLimit);
    const errors = [];
    if (total > limit) errors.push(`Total ${total} SKS melebihi batas ${limit} SKS.`);
    const seen = new Set();
    selected.forEach((el, index) => {
      if (seen.has(el.dataset.course)) errors.push('Satu mata kuliah hanya boleh memiliki satu kelas.');
      seen.add(el.dataset.course);
      selected.slice(index + 1).forEach(other => {
        if (el.dataset.day === other.dataset.day && el.dataset.start < other.dataset.end && el.dataset.end > other.dataset.start) {
          errors.push(`Bentrok: ${el.dataset.courseName} dan ${other.dataset.courseName}.`);
        }
      });
    });
    if (counter) {counter.textContent = `${total} / ${limit} SKS`; counter.style.color = total > limit ? '#a32531' : '';}
    if (feedback) {
      feedback.textContent = errors.length ? [...new Set(errors)].join(' ') : (selected.length ? `${selected.length} kelas · ${total} SKS. Tidak ada bentrok pada pilihan ini. Kuota diperiksa kembali saat pengajuan.` : 'Pilih sedikitnya satu kelas untuk menyimpan draft atau mengajukan KRS.');
      feedback.classList.toggle('has-errors', errors.length > 0);
      feedback.classList.toggle('is-valid', selected.length > 0 && !errors.length);
    }
    form.querySelectorAll('button[name="action"]').forEach(button => {
      button.disabled = button.dataset.policyDisabled === '1' || errors.length > 0 || !selected.length || form.dataset.submitting === 'true';
    });
  };
  form.addEventListener('change', update);
  form.querySelector('[data-use-recommended]')?.addEventListener('click', () => {
    boxes.forEach(box => {if (!box.disabled) box.checked = box.dataset.recommended === '1';});
    update();
  });
  form.querySelector('[data-clear-krs]')?.addEventListener('click', () => {
    boxes.forEach(box => {if (!box.disabled) box.checked = false;});
    update();
  });
  window.addEventListener('pageshow', update);
  update();
});

// Opening details for print prevents a collapsed semester from silently disappearing.
let printDetails = [];
window.addEventListener('beforeprint', () => {
  printDetails = [...document.querySelectorAll('.semester-panel, .assumptions, .planner-warnings')].map(el => [el, el.open]);
  printDetails.forEach(([el]) => {el.open = true;});
});
window.addEventListener('afterprint', () => {printDetails.forEach(([el, open]) => {el.open = open;});});
document.querySelector('[data-error-summary]')?.focus({preventScroll: false});

// Interactive course-priority line chart: filter by semester (clicking SVG nodes or pill buttons) and status.
document.querySelectorAll('[data-priority-chart]').forEach(root => {
  let activeSem = 'all';
  let activeStatus = 'all';

  const filter = root.querySelector('[data-priority-filter]');
  const semButtons = [...root.querySelectorAll('[data-sem-btn]')];
  const semNodes = [...root.querySelectorAll('[data-sem-node]')];
  const courseRows = [...root.querySelectorAll('[data-course-row]')];
  const emptyMsg = root.querySelector('[data-empty-filter]');
  const infoTitle = root.querySelector('[data-info-title]');
  const infoDetail = root.querySelector('[data-info-detail]');
  const defaultTitle = infoTitle?.textContent || '';
  const defaultDetail = infoDetail?.textContent || '';

  const update = () => {
    let visibleCount = 0;
    courseRows.forEach(row => {
      const matchSem = activeSem === 'all' || row.dataset.courseSem === String(activeSem);
      const matchStatus = activeStatus === 'all' || row.dataset.courseStatus === activeStatus;
      const show = matchSem && matchStatus;
      row.hidden = !show;
      if (show) visibleCount++;
    });

    if (emptyMsg) {
      emptyMsg.hidden = visibleCount > 0;
    }

    semButtons.forEach(btn => {
      const isSelected = btn.dataset.semBtn === String(activeSem);
      btn.classList.toggle('secondary', !isSelected);
      btn.style.background = isSelected ? '#2563eb' : '';
      btn.style.color = isSelected ? '#ffffff' : '';
      btn.style.borderColor = isSelected ? '#2563eb' : '';
    });

    const activeNode = semNodes.find(n => n.dataset.semester === String(activeSem));
    if (infoTitle && infoDetail) {
      if (activeNode) {
        infoTitle.textContent = `Filter Aktif: ${activeNode.dataset.label}`;
        infoDetail.textContent = `Target Rencana: ${activeNode.dataset.planned} SKS · MK Wajib: ${activeNode.dataset.wajib} SKS · Sudah Lulus: ${activeNode.dataset.lulus} SKS (${visibleCount} MK ditampilkan)`;
      } else {
        infoTitle.textContent = defaultTitle;
        infoDetail.textContent = defaultDetail;
      }
    }
  };

  semButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      activeSem = btn.dataset.semBtn;
      update();
    });
  });

  semNodes.forEach(node => {
    node.addEventListener('click', () => {
      const clickedSem = node.dataset.semester;
      activeSem = activeSem === clickedSem ? 'all' : clickedSem;
      update();
    });
  });

  filter?.addEventListener('change', () => {
    activeStatus = filter.value || 'all';
    update();
  });

  update();
});