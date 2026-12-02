(() => {
  const dialog = document.querySelector("#confirmation-dialog");
  const title = dialog.querySelector("#confirmation-title");
  const message = dialog.querySelector("#confirmation-message");
  const cancel = dialog.querySelector("[data-confirm-cancel]");
  const accept = dialog.querySelector("[data-confirm-accept]");
  let pendingForm = null;
  let pendingSubmitter = null;
  let confirmedForm = null;

  document.querySelectorAll("form[data-confirm-message]").forEach((form) => {
    form.addEventListener("submit", (event) => {
      if (confirmedForm === form) return;

      event.preventDefault();
      pendingForm = form;
      pendingSubmitter = event.submitter;
      title.textContent = form.dataset.confirmTitle;
      message.textContent = form.dataset.confirmMessage;
      accept.textContent = form.dataset.confirmAction;
      dialog.showModal();
      cancel.focus();
    });
    form.removeAttribute("onsubmit");
  });

  cancel.addEventListener("click", () => dialog.close());
  dialog.addEventListener("close", () => {
    if (dialog.open) return;
    pendingForm = null;
    pendingSubmitter = null;
  });
  accept.addEventListener("click", () => {
    const form = pendingForm;
    const submitter = pendingSubmitter;
    dialog.close();
    confirmedForm = form;
    try {
      if (submitter) {
        form.requestSubmit(submitter);
      } else {
        form.requestSubmit();
      }
    } finally {
      confirmedForm = null;
    }
  });
})();
