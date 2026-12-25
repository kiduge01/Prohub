// The site works without this file. It only hides fields that do not apply, counts skills and asks before removing things.

const serviceForm = document.querySelector('[data-service-form]');
if (serviceForm) {
  const refresh = () => {
    const slot = serviceForm.booking_style.value === 'slot';
    const pricing = serviceForm.pricing.value;
    serviceForm.querySelector('[data-for=slot]').hidden = !slot;
    serviceForm.querySelector('[data-for=quote]').hidden = slot;
    serviceForm.querySelector('[data-for=price]').hidden = !slot && pricing === 'quote';
  };
  serviceForm.addEventListener('change', refresh);
  refresh();
}

// Once the most skills allowed are ticked, the others wait until one is taken off.
const skillForm = document.querySelector('[data-max]');
if (skillForm) {
  const boxes = [...skillForm.querySelectorAll('[name="skills[]"]')];
  const refresh = () => {
    const full = boxes.filter((box) => box.checked).length >= Number(skillForm.dataset.max);
    boxes.forEach((box) => { box.disabled = full && !box.checked; });
  };
  skillForm.addEventListener('change', refresh);
  refresh();
}

document.addEventListener('submit', (event) => {
  const question = event.target.dataset.confirm;
  if (question && !window.confirm(question)) {
    event.preventDefault();
    return;
  }
  // Stops a double tap from sending the form twice.
  const button = event.target.querySelector('button:not([type=button])');
  if (button && event.target.method === 'post') {
    setTimeout(() => { button.disabled = true; }, 0);
  }
});

// Coming back with the browser's back button must not leave a button switched off.
window.addEventListener('pageshow', () => {
  document.querySelectorAll('button:disabled').forEach((button) => { button.disabled = false; });
});

// Waiting for a mobile money approval: look again every few seconds.
const waiting = document.querySelector('[data-refresh]');
if (waiting) {
  setTimeout(() => window.location.reload(), Number(waiting.dataset.refresh) * 1000);
}
