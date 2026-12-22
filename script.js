(() => {
  const menuButton = document.querySelector('.menu-toggle');
  const nav = document.querySelector('.main-nav');
  if (menuButton && nav) {
    menuButton.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      menuButton.setAttribute('aria-expanded', String(open));
    });
    nav.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
      nav.classList.remove('open');
      menuButton.setAttribute('aria-expanded', 'false');
    }));
  }

  const revealItems = document.querySelectorAll('.section-heading, .book-card, .timeline-item, .publication-list > div, .about-photo, .about-content, .platform-group');
  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    revealItems.forEach(item => item.classList.add('reveal'));
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('visible');
        observer.unobserve(entry.target);
      }
    }), { threshold: 0.12 });
    revealItems.forEach(item => observer.observe(item));
  }

  const form = document.getElementById('contact-form');
  if (!form) return;
  const status = document.getElementById('form-status');
  const button = form.querySelector('button[type="submit"]');
  let csrfToken = '';

  fetch('csrf.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
    .then(response => response.ok ? response.json() : Promise.reject())
    .then(data => { csrfToken = data.token || ''; })
    .catch(() => { csrfToken = ''; });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    status.textContent = '';
    status.className = 'form-status';
    if (!form.reportValidity()) return;
    if (!csrfToken) {
      status.textContent = 'Не удалось подготовить защищённую отправку. Обновите страницу и попробуйте ещё раз.';
      status.classList.add('error');
      return;
    }
    button.disabled = true;
    button.innerHTML = 'Отправляем…';
    try {
      const data = new FormData(form);
      data.append('csrf_token', csrfToken);
      const response = await fetch('send.php', { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || 'Не удалось отправить сообщение.');
      status.textContent = 'Спасибо! Сообщение отправлено.';
      status.classList.add('success');
      form.reset();
      const tokenResponse = await fetch('csrf.php', { credentials: 'same-origin' });
      if (tokenResponse.ok) csrfToken = (await tokenResponse.json()).token || '';
    } catch (error) {
      status.textContent = error.message || 'Произошла ошибка. Попробуйте позже или напишите на электронную почту.';
      status.classList.add('error');
    } finally {
      button.disabled = false;
      button.innerHTML = 'Отправить сообщение <span>↗</span>';
    }
  });
})();
