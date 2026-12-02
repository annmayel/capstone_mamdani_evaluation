(() => {
  const search = document.getElementById('evaluator-search');
  if (search) search.closest('.evaluator-search').hidden = false;
  const options = [...document.querySelectorAll('[data-evaluator-option]')];
  const empty = document.querySelector('.evaluator-empty');
  search?.addEventListener('input', () => {
    const query = search.value.trim().toLocaleLowerCase();
    let visible = 0;
    options.forEach(option => {
      option.hidden = !option.textContent.toLocaleLowerCase().includes(query);
      if (!option.hidden) visible++;
    });
    if (empty) empty.hidden = visible !== 0;
  });

  const project = document.getElementById('project-select');
  const inputs = [...document.querySelectorAll('.evaluator-option input[type="checkbox"]')];
  const original = inputs.map(input => input.checked);
  const changed = () => inputs.some((input, index) => input.checked !== original[index]);
  const allowNavigation = () => !changed() || window.confirm('Discard unsaved evaluator selections?');
  if (project) {
    const initialProject = project.value;
    const projectForm = document.getElementById('project-load-form');
    projectForm.addEventListener('submit', event => {
      if (!allowNavigation()) { event.preventDefault(); project.value = initialProject; }
    });
    project.addEventListener('change', () => {
      if (project.value) projectForm.requestSubmit();
    });
  }
  document.querySelectorAll('.assignment-edit').forEach(link => {
    link.addEventListener('click', event => { if (!allowNavigation()) event.preventDefault(); });
  });
})();
