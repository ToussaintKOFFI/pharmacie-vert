document.querySelectorAll('[data-document-print]').forEach((button) => {
  button.addEventListener('click', () => {
    const frame = document.getElementById('document-preview-frame');
    if (!frame?.contentWindow) return;
    frame.contentWindow.focus();
    frame.contentWindow.print();
  });
});
