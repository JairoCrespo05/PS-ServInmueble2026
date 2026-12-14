(() => {
  const search = document.getElementById("userPropertiesSearch");
  if (!search) return;

  const cards = [...document.querySelectorAll("[data-user-property-card]")];
  const summary = document.getElementById("userPropertiesPageSummary");
  const pagination = document.getElementById("userPropertiesPagination");
  const noResults = document.getElementById("userPropertiesNoResults");
  const normalize = (value) => value.normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLocaleLowerCase("es")
    .trim();
  const propertyPager = window.createListPaginator(cards, pagination, summary, "inmuebles");
  const servicePagers = new Map();

  cards.forEach((card) => {
    const list = card.querySelector("[data-user-property-services]");
    if (!list) return;
    const rows = [...list.querySelectorAll("[data-user-property-service-row]")];
    servicePagers.set(card, {
      rows,
      pager: window.createListPaginator(
        rows,
        card.querySelector(".user-property-services .list-pagination"),
        card.querySelector(".user-property-services .list-pagination-summary"),
        "servicios",
      ),
    });
  });

  function filterProperties() {
    const query = normalize(search.value);
    const matchingCards = cards.filter((card) => {
      const propertyInfo = [
        card.querySelector(".user-property-card-header")?.textContent || "",
        card.querySelector(".user-property-address")?.textContent || "",
        card.querySelector(".user-property-facts")?.textContent || "",
      ].join(" ");
      const propertyMatches = normalize(propertyInfo).includes(query);
      const serviceData = servicePagers.get(card);
      if (serviceData) {
        const matchingServices = propertyMatches || query === ""
          ? serviceData.rows
          : serviceData.rows.filter((row) => normalize(row.textContent).includes(query));
        serviceData.pager.update(matchingServices);
        return propertyMatches || matchingServices.length > 0;
      }
      return propertyMatches;
    });

    propertyPager.update(matchingCards);
    noResults.hidden = matchingCards.length > 0;
  }

  search.addEventListener("input", filterProperties);
  filterProperties();
})();
