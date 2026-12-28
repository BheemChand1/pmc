const toggle = document.querySelector('.menu-toggle');
const menu = document.querySelector('.nav-links');
if (toggle && menu) toggle.addEventListener('click', () => menu.classList.toggle('open'));

document.querySelectorAll('[data-mock-form]').forEach(form => {
  form.addEventListener('submit', e => {
    e.preventDefault();
    const note = form.querySelector('.form-message');
    if (note) note.textContent = 'Demo UI only — connect this form to your backend/API when ready.';
  });
});
