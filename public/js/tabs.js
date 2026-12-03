// Даалгавар 2: tab. Эхэнд цэвэр функцууд, доор нь DOM хэсэг.

/**
 * Индексийг [0, length) мужид эргүүлж оруулна: -1 → length-1, length → 0.
 * Жагсаалт хоосон бол хүчинтэй индекс байхгүй тул -1 буцаана.
 */
export function wrapIndex(index, length) {
  if (!Number.isInteger(length) || length <= 0) return -1;
  return ((index % length) + length) % length;
}

/**
 * Дарсан товчноос дараагийн tab-ын индексийг тооцно (WAI-ARIA tabs загвар).
 * Сумнаас өөр товч бол null буцааж, үйлдэл хийхгүй гэдгийг илэрхийлнэ.
 */
export function tabIndexFromKey(key, current, length) {
  if (length <= 0) return null;
  switch (key) {
    case "ArrowRight":
    case "ArrowDown":
      return wrapIndex(current + 1, length);
    case "ArrowLeft":
    case "ArrowUp":
      return wrapIndex(current - 1, length);
    case "Home":
      return 0;
    case "End":
      return length - 1;
    default:
      return null;
  }
}

/** Сонгосон tab-д тохирох зургуудыг шинэ массиваар буцаана. "all" бол бүгдийг. */
export function filterByTab(items, tab) {
  if (!tab || tab === "all") return [...items];
  return items.filter((item) => item.category === tab);
}

// ---------- DOM хэсэг ----------

/**
 * role="tablist" элементийг гараар удирдагдах tab болгоно.
 * Roving tabindex: зөвхөн сонгосон tab Tab товчоор хүрэгдэнэ (tabIndex=0),
 * бусад нь -1, тэдгээрийн хооронд сумаар шилжинэ.
 */
export function initTabs(tablist, { onChange } = {}) {
  const tabs = [...tablist.querySelectorAll('[role="tab"]')];
  let current = Math.max(
    0,
    tabs.findIndex((tab) => tab.getAttribute("aria-selected") === "true"),
  );

  function select(index, { focus = true } = {}) {
    current = wrapIndex(index, tabs.length);
    tabs.forEach((tab, i) => {
      const selected = i === current;
      tab.setAttribute("aria-selected", String(selected));
      tab.tabIndex = selected ? 0 : -1;
    });
    const tab = tabs[current];
    const panel = document.getElementById(tab.getAttribute("aria-controls"));
    panel?.setAttribute("aria-labelledby", tab.id);
    if (focus) tab.focus();
    onChange?.(tab.dataset.tab, current);
  }

  tablist.addEventListener("click", (event) => {
    const tab = event.target.closest('[role="tab"]');
    if (tab) select(tabs.indexOf(tab));
  });

  tablist.addEventListener("keydown", (event) => {
    const next = tabIndexFromKey(event.key, current, tabs.length);
    if (next === null) return;
    event.preventDefault(); // сум хуудсыг гүйлгэхээс сэргийлнэ
    select(next);
  });

  select(current, { focus: false });

  return {
    select,
    get current() {
      return current;
    },
  };
}
