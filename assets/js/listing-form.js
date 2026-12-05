/*
 * Create / edit listing form: photo previews, character counter, course
 * picker and the two AI helpers (description writer, price advisor).
 * The server validates everything again; these checks only give quick feedback.
 */
(function () {
  'use strict';

  const form = document.getElementById('listingForm');
  if (!form) return;
  const { api, toast } = window.CampusCart;

  const maxImages = Number(form.dataset.maxImages);
  const maxBytes = Number(form.dataset.maxMb) * 1024 * 1024;
  const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

  /* ---------- Photos ---------- */
  const fileInput = document.getElementById('images');
  const dropzone = document.getElementById('dropzone');
  const previews = document.getElementById('newPreviews');
  const slotsInfo = document.getElementById('slotsInfo');

  function slotsLeft() {
    const existing = Number(form.dataset.existingImages);
    const removed = form.querySelectorAll('[data-remove-image]:checked').length;
    return maxImages - existing + removed;
  }

  function updateSlots() {
    const left = slotsLeft() - fileInput.files.length;
    slotsInfo.textContent =
      left >= 0 ? `${left} photo slot(s) left` : `Too many photos: remove ${-left}`;
    slotsInfo.classList.toggle('text-danger', left < 0);
  }

  function renderPreviews() {
    previews.replaceChildren();
    const problems = [];
    Array.from(fileInput.files).forEach((file) => {
      if (!allowedTypes.includes(file.type))
        problems.push(`${file.name} is not a supported image.`);
      else if (file.size > maxBytes)
        problems.push(`${file.name} is larger than ${form.dataset.maxMb} MB.`);
      const box = document.createElement('div');
      box.className = 'image-preview';
      if (allowedTypes.includes(file.type)) {
        const img = document.createElement('img');
        img.alt = `New photo ${file.name}`;
        img.src = URL.createObjectURL(file);
        img.onload = () => URL.revokeObjectURL(img.src);
        box.append(img);
      }
      previews.append(box);
    });
    if (fileInput.files.length > slotsLeft())
      problems.push(`You can add at most ${slotsLeft()} photo(s).`);
    if (problems.length) toast(problems.join(' '), 'warning');
    updateSlots();
  }

  fileInput?.addEventListener('change', renderPreviews);
  form.querySelectorAll('[data-remove-image]').forEach((box) => {
    box.addEventListener('change', () => {
      box.closest('.image-preview').classList.toggle('is-removed', box.checked);
      updateSlots();
    });
  });
  ['dragenter', 'dragover'].forEach((type) =>
    dropzone?.addEventListener(type, () => dropzone.classList.add('is-dragover')),
  );
  ['dragleave', 'drop'].forEach((type) =>
    dropzone?.addEventListener(type, () => dropzone.classList.remove('is-dragover')),
  );

  /* ---------- Description counter ---------- */
  const description = document.getElementById('description');
  const counter = document.getElementById('descriptionCount');
  const updateCount = () => {
    counter.textContent = String(description.value.length);
  };
  description.addEventListener('input', updateCount);
  updateCount();

  /* ---------- Course picker ---------- */
  const courseSearch = document.getElementById('courseSearch');
  const courseResults = document.getElementById('courseResults');
  const selected = document.getElementById('selectedCourses');
  let courseTimer = null;

  function selectedIds() {
    return Array.from(selected.querySelectorAll('input[name="course_ids[]"]')).map((i) => i.value);
  }

  function addCourse(course) {
    if (selectedIds().includes(String(course.id))) return;
    if (selectedIds().length >= 10) {
      toast('A listing can be linked to at most 10 courses.', 'warning');
      return;
    }
    const chip = document.createElement('span');
    chip.className = 'course-chip';
    chip.dataset.courseId = course.id;
    const code = document.createElement('strong');
    code.textContent = course.course_code;
    const hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'course_ids[]';
    hidden.value = course.id;
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'btn-close btn-sm ms-1';
    remove.setAttribute('aria-label', `Remove ${course.course_code}`);
    remove.dataset.removeCourse = '';
    chip.append(code, document.createTextNode(` ${course.course_name}`), hidden, remove);
    selected.append(chip);
  }

  selected.addEventListener('click', (event) => {
    if (event.target.matches('[data-remove-course]')) event.target.closest('.course-chip').remove();
  });

  courseSearch.addEventListener('input', () => {
    clearTimeout(courseTimer);
    const q = courseSearch.value.trim();
    if (q.length < 2) {
      courseResults.replaceChildren();
      return;
    }
    courseTimer = setTimeout(async () => {
      try {
        const data = await api(`api/courses.php?q=${encodeURIComponent(q)}`);
        courseResults.replaceChildren();
        if (!data.courses.length) {
          const none = document.createElement('div');
          none.className = 'list-group-item small text-muted';
          none.textContent = 'No matching courses';
          courseResults.append(none);
        }
        data.courses.forEach((course) => {
          const item = document.createElement('button');
          item.type = 'button';
          item.className = 'list-group-item list-group-item-action small';
          item.setAttribute('role', 'option');
          const code = document.createElement('strong');
          code.textContent = course.course_code;
          const meta = document.createElement('span');
          meta.className = 'text-muted';
          meta.textContent = ` · ${course.department}, ${course.semester}`;
          item.append(code, document.createTextNode(` ${course.course_name}`), meta);
          item.addEventListener('click', () => {
            addCourse(course);
            courseResults.replaceChildren();
            courseSearch.value = '';
            courseSearch.focus();
          });
          courseResults.append(item);
        });
      } catch (err) {
        toast(err.message, 'error');
      }
    }, 300);
  });

  /* ---------- AI helpers ---------- */
  function fieldValues() {
    return {
      title: document.getElementById('title').value,
      category_id: document.getElementById('category_id').value,
      item_condition: document.getElementById('item_condition').value,
    };
  }

  function setBusy(button, busy, label) {
    button.disabled = busy;
    if (busy) {
      button.dataset.label = button.innerHTML;
      const spinner = document.createElement('span');
      spinner.className = 'spinner-border spinner-border-sm me-1';
      spinner.setAttribute('aria-hidden', 'true');
      button.replaceChildren(spinner, document.createTextNode(label));
    } else if (button.dataset.label) {
      button.innerHTML = button.dataset.label;
    }
  }

  function aiBox(container, title) {
    container.hidden = false;
    container.replaceChildren();
    const box = document.createElement('div');
    box.className = 'ai-panel';
    const label = document.createElement('div');
    label.className = 'ai-label mb-2';
    label.innerHTML = '<i class="bi bi-stars" aria-hidden="true"></i>';
    label.append(document.createTextNode(title));
    box.append(label);
    container.append(box);
    return box;
  }

  // AI feature 2: description writer
  const describeBtn = document.getElementById('aiDescribeBtn');
  const describeResult = document.getElementById('aiDescribeResult');
  describeBtn?.addEventListener('click', async () => {
    setBusy(describeBtn, true, 'Writing…');
    try {
      const data = await api('api/generate-description.php', {
        method: 'POST',
        data: { ...fieldValues(), details: description.value },
      });
      const box = aiBox(describeResult, 'AI suggestion: review before using');
      const text = document.createElement('p');
      text.className = 'description-text small mb-2';
      text.textContent = data.description;
      const note = document.createElement('p');
      note.className = 'small text-muted mb-2';
      note.textContent =
        'AI can make mistakes. Check that every detail is true for your item, then edit freely.';
      const use = document.createElement('button');
      use.type = 'button';
      use.className = 'btn btn-sm btn-primary me-2';
      use.textContent = 'Use this description';
      use.addEventListener('click', () => {
        description.value = data.description;
        updateCount();
        describeResult.hidden = true;
        description.focus();
      });
      const dismiss = document.createElement('button');
      dismiss.type = 'button';
      dismiss.className = 'btn btn-sm btn-light';
      dismiss.textContent = 'Discard';
      dismiss.addEventListener('click', () => {
        describeResult.hidden = true;
      });
      box.append(text, note, use, dismiss);
    } catch (err) {
      toast(err.message, 'error');
    } finally {
      setBusy(describeBtn, false);
    }
  });

  // AI feature 1: price advisor
  const priceBtn = document.getElementById('aiPriceBtn');
  const priceResult = document.getElementById('aiPriceResult');
  const priceInput = document.getElementById('price');
  priceBtn?.addEventListener('click', async () => {
    setBusy(priceBtn, true, 'Checking similar items…');
    try {
      const listingId = new URLSearchParams(window.location.search).get('id');
      const data = await api('api/suggest-price.php', {
        method: 'POST',
        data: { ...fieldValues(), description: description.value, listing_id: listingId },
      });
      const a = data.advice;
      const money = (v) =>
        Number(v) === 0 ? 'Free' : `${a.currency}${Number(v).toLocaleString()}`;
      const box = aiBox(
        priceResult,
        a.source === 'ai' ? 'AI price estimate' : 'Estimate from similar listings',
      );
      const range = document.createElement('div');
      range.className = 'fw-bold fs-5';
      range.textContent = `${money(a.min_price)} – ${money(a.max_price)}`;
      const meta = document.createElement('div');
      meta.className = 'small mb-2';
      meta.innerHTML = 'Suggested start: <strong></strong> · confidence <span></span>';
      meta.querySelector('strong').textContent = money(a.suggested_price);
      const conf = meta.querySelector('span');
      conf.textContent = a.confidence;
      conf.className = `fw-semibold confidence-${a.confidence}`;
      const why = document.createElement('p');
      why.className = 'small text-muted mb-2';
      why.textContent = `${a.explanation} Based on ${a.comparables} comparable CampusCart listing(s). This is only a suggestion; you choose the price.`;
      const use = document.createElement('button');
      use.type = 'button';
      use.className = 'btn btn-sm btn-primary';
      use.textContent = `Use ${money(a.suggested_price)}`;
      use.addEventListener('click', () => {
        priceInput.value = a.suggested_price;
        priceInput.focus();
      });
      box.append(range, meta, why, use);
    } catch (err) {
      toast(err.message, 'error');
    } finally {
      setBusy(priceBtn, false);
    }
  });
})();
