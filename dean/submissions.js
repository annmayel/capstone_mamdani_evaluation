document.querySelectorAll('[data-preview-submission]').forEach(button => {
  button.addEventListener('click', () => {
    window.parent.postMessage({
      type: 'dean:preview-submission',
      submissionId: button.dataset.previewSubmission
    }, window.location.origin);
  });
});

document.querySelectorAll('[data-dean-table]').forEach(container => {
  container.querySelector('[data-submissions-reset]')?.addEventListener('click', () => {
    container.querySelectorAll('[data-table-search], [data-table-filter]').forEach(control => {
      control.value = '';
      control.dispatchEvent(new Event(control.matches('[data-table-search]') ? 'input' : 'change', { bubbles: true }));
    });
  });
});
