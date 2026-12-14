(() => {
  const PAGE_SIZE = 10;

  window.createListPaginator = (items, navigation, summary, label) => {
    let matchingItems = [];
    let currentPage = 1;

    const render = () => {
      const pageCount = Math.max(1, Math.ceil(matchingItems.length / PAGE_SIZE));
      currentPage = Math.min(currentPage, pageCount);
      const start = (currentPage - 1) * PAGE_SIZE;
      const visibleItems = new Set(matchingItems.slice(start, start + PAGE_SIZE));

      items.forEach((item) => { item.hidden = !visibleItems.has(item); });
      summary.textContent = matchingItems.length
        ? `Mostrando ${start + 1}-${Math.min(start + PAGE_SIZE, matchingItems.length)} de ${matchingItems.length} ${label}`
        : `Mostrando 0 ${label}`;

      navigation.replaceChildren();
      navigation.hidden = matchingItems.length === 0 || pageCount <= 1;

      const addButton = (text, page, accessibleLabel, current = false) => {
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = text;
        button.setAttribute("aria-label", accessibleLabel);
        if (current) button.setAttribute("aria-current", "page");
        button.addEventListener("click", () => {
          currentPage = page;
          render();
        });
        navigation.append(button);
      };

      if (pageCount <= 1) return;
      if (currentPage > 1) addButton("Anterior", currentPage - 1, "Página anterior");

      const pages = [...new Set([1, currentPage - 1, currentPage, currentPage + 1, pageCount])]
        .filter((page) => page >= 1 && page <= pageCount)
        .sort((left, right) => left - right);
      let previousPage = 0;
      pages.forEach((page) => {
        if (page - previousPage > 1) {
          const gap = document.createElement("span");
          gap.textContent = "...";
          gap.setAttribute("aria-hidden", "true");
          navigation.append(gap);
        }
        addButton(String(page), page, `Página ${page}`, page === currentPage);
        previousPage = page;
      });

      if (currentPage < pageCount) addButton("Siguiente", currentPage + 1, "Página siguiente");
    };

    return {
      update(nextItems, resetPage = true) {
        matchingItems = nextItems;
        if (resetPage) currentPage = 1;
        render();
      },
    };
  };
})();
