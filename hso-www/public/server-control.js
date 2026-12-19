'use strict';
const controlPanel = document.querySelector('[data-server-status][data-busy="1"]');
if (controlPanel) {
  const form = controlPanel.querySelector('[data-server-command]');
  const label = controlPanel.querySelector('[data-state-label]');
  const database = controlPanel.querySelector('[data-state-database]');
  const ports = controlPanel.querySelector('[data-state-ports]');
  const message = controlPanel.querySelector('[data-state-message]');

  async function refresh() {
    try {
      const response = await fetch(controlPanel.dataset.serverStatus, {cache: 'no-store', credentials: 'same-origin'});
      if (!response.ok) throw new Error('status');
      const state = await response.json();
      label.textContent = state.label;
      label.className = 'tag ' + state.tone;
      database.textContent = state.database;
      ports.textContent = state.ports;
      ports.hidden = !state.ports;
      message.textContent = state.message;
      message.hidden = !state.message;
      form.elements.server_revision.value = state.revision;
      form.elements.instance_id.value = state.instance_id;
      for (const button of form.querySelectorAll('button[name="server_action"]')) {
        button.disabled = !state.can[button.value];
      }
      if (state.busy) window.setTimeout(refresh, 1500);
    } catch {
      message.hidden = false;
      message.textContent = 'Chưa đọc được tiến độ. Dùng Làm mới trạng thái để kiểm tra lại.';
    }
  }
  window.setTimeout(refresh, 1000);
}
