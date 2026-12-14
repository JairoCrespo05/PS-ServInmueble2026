const cards = [...document.querySelectorAll("[data-service-card]")];
const searchInput = document.querySelector("#search-service");
const categoryFilter = document.querySelector("#filter-category");
const emptyState = document.querySelector("#empty-state");
const serviceList = document.querySelector("#service-list");

if (searchInput && categoryFilter && emptyState && serviceList) {
  const normalize = (value) => value.normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLocaleLowerCase("es")
    .trim();
  const servicePager = window.createListPaginator(
    cards,
    document.querySelector("#servicePagination"),
    document.querySelector("#servicePageSummary"),
    "servicios",
  );
  const associationPagers = new Map();
  cards.forEach((card) => {
    const tableWrap = card.querySelector(".association-table-wrap");
    if (!tableWrap) return;
    const rows = [...tableWrap.querySelectorAll("[data-service-association]")];
    associationPagers.set(card, {
      rows,
      pager: window.createListPaginator(
        rows,
        tableWrap.querySelector(".list-pagination"),
        tableWrap.querySelector(".list-pagination-summary"),
        "inmuebles",
      ),
    });
  });

  function filterServices() {
    const query = normalize(searchInput.value);
    const category = categoryFilter.value;
    const filteredCards = cards.filter((card) => {
      const visible = normalize(card.dataset.search).includes(query)
        && (!category || card.dataset.category === category);
      const associationData = associationPagers.get(card);
      if (associationData) {
        const headerMatches = normalize(card.querySelector(".service-head").textContent).includes(query);
        const matchingRows = headerMatches || query === ""
          ? associationData.rows
          : associationData.rows.filter((row) => normalize(row.textContent).includes(query));
        associationData.pager.update(matchingRows);
      }
      return visible;
    });

    servicePager.update(filteredCards);
    emptyState.classList.toggle("visible", filteredCards.length === 0);
    serviceList.hidden = filteredCards.length === 0;
  }

  searchInput.addEventListener("input", filterServices);
  categoryFilter.addEventListener("change", filterServices);
  filterServices();
}

document.querySelectorAll("[data-toggle-associations]").forEach((button) => {
  let animation = null;

  button.addEventListener("click", () => {
    const panel = document.getElementById(button.getAttribute("aria-controls"));
    const expanded = button.getAttribute("aria-expanded") === "true";
    const startHeight = panel.hidden ? 0 : panel.getBoundingClientRect().height;

    if (animation) animation.cancel();
    panel.hidden = false;
    panel.inert = expanded;
    button.setAttribute("aria-expanded", String(!expanded));
    button.setAttribute(
      "aria-label",
      `${expanded ? "Ver" : "Ocultar"} inmuebles asociados a ${button.closest("[data-service-card]").querySelector(".service-name").textContent.trim()}`,
    );
    button.title = `${expanded ? "Ver" : "Ocultar"} inmuebles`;
    button.querySelector(".icon").textContent = expanded ? "expand_more" : "expand_less";

    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      panel.hidden = expanded;
      panel.style.overflow = "";
      animation = null;
      return;
    }

    const endHeight = expanded ? 0 : panel.getBoundingClientRect().height;
    panel.style.overflow = "hidden";
    animation = panel.animate(
      [{ height: `${startHeight}px` }, { height: `${endHeight}px` }],
      { duration: 250, easing: "ease-in-out" },
    );
    animation.onfinish = () => {
      panel.hidden = expanded;
      panel.style.overflow = "";
      animation = null;
    };
  });
});

const associateModal = document.querySelector("#associate-modal");
const associateForm = document.querySelector("#associate-form");
const serviceSelect = document.querySelector("#associate-service");
const serviceIdInput = document.querySelector("#associate-service-id");
const serviceLockedInput = document.querySelector("#service-locked");
const serviceLockNote = document.querySelector("#service-lock-note");
const propertySelect = document.querySelector("#associate-property");
const initialPropertyOptions = [...propertySelect.options].slice(1);
const serviceField = document.querySelector("#service-field");
const propertyField = document.querySelector("#property-field");
const associationSelection = document.querySelector("#association-selection");
const associateTitle = document.querySelector("#associate-title");
const associateDescription = document.querySelector("#associate-description");
const saveAssociation = document.querySelector("#save-association");
const closeAssociateModal = () => associateModal.classList.remove("open");

function updateAvailableProperties() {
  const selectedService = serviceSelect.selectedOptions[0];
  const associatedIds = selectedService
    ? JSON.parse(selectedService.dataset.associatedIds || "[]").map(String)
    : [];
  const selectedProperty = propertySelect.value;

  initialPropertyOptions.forEach((option) => {
    option.disabled = associatedIds.includes(option.value);
  });

  if (associatedIds.includes(selectedProperty)) {
    propertySelect.value = "";
  }
}

function setService(serviceId, locked) {
  serviceSelect.value = serviceId;
  serviceSelect.disabled = locked;
  serviceIdInput.value = serviceId;
  serviceLockedInput.value = locked ? "1" : "0";
  serviceLockNote.hidden = !locked;
  updateAvailableProperties();
}

function setAssociationMode(editing) {
  associationSelection.hidden = editing;
  serviceField.hidden = editing;
  propertyField.hidden = editing;
  associateTitle.textContent = editing ? "Modificar asociacion" : "Asociar servicio a inmueble";
  associateDescription.textContent = editing
    ? "Actualiza el estado y los datos registrados para este servicio."
    : "Registra el vinculo y los datos de identificacion del servicio.";
  saveAssociation.textContent = editing ? "Guardar cambios" : "Guardar asociacion";
}

document.querySelector("#open-associate")?.addEventListener("click", () => {
  associateForm.reset();
  associateForm.action = associateForm.dataset.associateAction;
  setAssociationMode(false);
  setService("", false);
  updateAvailableProperties();
  associateModal.classList.add("open");
});
document.querySelectorAll("[data-associate-service]").forEach((button) => {
  button.addEventListener("click", () => {
    associateForm.reset();
    associateForm.action = associateForm.dataset.associateAction;
    setAssociationMode(false);
    setService(button.dataset.serviceId, true);
    associateModal.classList.add("open");
  });
});
document.querySelectorAll("[data-edit-association]").forEach((button) => {
  button.addEventListener("click", () => {
    associateForm.reset();
    associateForm.action = `${associateForm.dataset.associateAction.replace(/\/asociar$/, "")}/asociaciones/${button.dataset.id}`;
    setAssociationMode(true);
    setService(button.dataset.serviceId, true);
    propertySelect.value = button.dataset.propertyId;
    associateForm.elements.namedItem("titular_inmueble").value = button.dataset.holder;
    associateForm.elements.namedItem("estado_vinculacion").value = button.dataset.status;
    associateForm.elements.namedItem("nro_medidor").value = button.dataset.meter;
    associateForm.elements.namedItem("nro_cuenta_contrato").value = button.dataset.account;
    associateForm.elements.namedItem("cod_pago_electronico").value = button.dataset.payment;
    associateForm.elements.namedItem("domicilio_facturacion").value = button.dataset.billing;
    associateModal.classList.add("open");
  });
});
serviceSelect.addEventListener("change", () => {
  serviceIdInput.value = serviceSelect.value;
  updateAvailableProperties();
});
document.querySelector("#close-associate").addEventListener("click", closeAssociateModal);
document.querySelector("#cancel-associate").addEventListener("click", closeAssociateModal);
associateModal.addEventListener("click", (event) => {
  if (event.target === associateModal) closeAssociateModal();
});
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape") closeAssociateModal();
});
if (serviceLockedInput.value === "1") {
  setService(serviceIdInput.value, true);
} else {
  serviceIdInput.value = serviceSelect.value;
  updateAvailableProperties();
}
setAssociationMode(associateModal.dataset.editing === "true");
