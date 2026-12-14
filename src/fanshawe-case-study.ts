/** Keep the month-by-month report usable by pointer, keyboard and screen readers. */
export function connectFanshaweReport(main: HTMLElement): () => void {
  const list = main.querySelector<HTMLElement>('[data-fds-month-tabs]');
  if (!list) return () => {};
  const tabs = Array.from(list.querySelectorAll<HTMLButtonElement>('[role="tab"]'));
  const panels = tabs.map(tab => main.querySelector<HTMLElement>(`#${tab.getAttribute('aria-controls')}`));
  const status = main.querySelector<HTMLElement>('[data-fds-month-status]');
  const figures = Array.from(main.querySelectorAll<SVGElement>('[data-fds-chart-month]'));
  let selected = Math.max(0, tabs.findIndex(tab => tab.getAttribute('aria-selected') === 'true'));

  const select = (index: number, focus: boolean) => {
    if (index < 0 || index >= tabs.length) return;
    selected = index;
    tabs.forEach((tab, i) => {
      const active = i === selected;
      tab.setAttribute('aria-selected', String(active));
      tab.tabIndex = active ? 0 : -1;
      const panel = panels[i];
      if (panel) panel.hidden = !active;
    });
    figures.forEach(figure => figure.classList.toggle('fds-chart-month--selected', figure.dataset.fdsChartMonth === String(index)));
    if (focus) {
      tabs[selected].focus({ preventScroll: true });
      tabs[selected].scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'instant' });
    }
    if (status) status.textContent = `${tabs[selected].dataset.fdsMonthName} 2026 results selected.`;
  };
  const click = (event: MouseEvent) => {
    if (!(event.target instanceof Element)) return;
    const tab = event.target.closest<HTMLButtonElement>('[role="tab"]');
    if (tab && tabs.includes(tab)) select(tabs.indexOf(tab), false);
  };
  const key = (event: KeyboardEvent) => {
    if (!(event.target instanceof HTMLButtonElement) || !tabs.includes(event.target)) return;
    let next: number;
    if (event.key === 'ArrowRight') next = (selected + 1) % tabs.length;
    else if (event.key === 'ArrowLeft') next = (selected + tabs.length - 1) % tabs.length;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = tabs.length - 1;
    else return;
    event.preventDefault();
    select(next, true);
  };
  select(selected, false);
  list.addEventListener('click', click);
  list.addEventListener('keydown', key);
  return () => { list.removeEventListener('click', click); list.removeEventListener('keydown', key); };
}
