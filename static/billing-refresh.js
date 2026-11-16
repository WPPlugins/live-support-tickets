/* Native administrator cache refresh; each authenticated request reads one bounded page. */
(function () {
  'use strict';
  var config = window.vwsBillingRefresh;
  if (!config) return;
  var stopped = false;
  var controller = new AbortController();
  window.addEventListener('pagehide', function () { stopped = true; controller.abort(); }, {once: true});
  var status = document.getElementById('vws-billing-refresh-status');
  var attempts = 0;
  async function step() {
    if (stopped) return;
    try {
      var data = new URLSearchParams({action: 'vws_billing_recent_refresh', mode: config.mode, nonce: config.nonce});
      var response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body: data, signal: controller.signal});
      var result = await response.json();
      if (stopped) return;
      if (!response.ok || !result.success || result.data.state === 'failed') {
        if (status) status.textContent = config.failed || 'Recent billing refresh failed. Review Sync & security.';
        return;
      }
      if (result.data.state === 'complete') {
        if (status) status.textContent = config.complete || 'Recent orders and payments refreshed.';
        if (config.reload) window.location.reload();
        return;
      }
      if (result.data.state !== 'running' || ++attempts >= 12) {
        if (status) status.textContent = config.queued || 'Refresh is continuing in the background. Reload to see progress.';
        return;
      }
      window.setTimeout(step, 1500);
    } catch (error) {
      if (!stopped && status) status.textContent = config.failed || 'Recent billing refresh failed. Review Sync & security.';
    }
  }
  step();
}());
