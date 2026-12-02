const VIEW_TIME = 600;

// Use the viewport so the browser accounts for clipping by the scroll panel and page.
export default class MessageReadObserver {
  constructor(send) {
    this.send = send;
    this.watching = new Set();
    this.visible = new Set();
    this.timers = new Map();
    this.pending = new Set();
    this.reported = new Set();
    this.closed = false;
    this.sending = false;
    this.observer = new IntersectionObserver(this.onIntersect, { threshold: 0.01 });
    document.addEventListener('visibilitychange', this.onFocusChange);
    window.addEventListener('focus', this.onFocusChange);
    window.addEventListener('blur', this.onFocusChange);
  }

  observe(nodes) {
    const current = new Set(nodes);
    for (const node of this.watching) {
      if (!current.has(node) || this.reported.has(node.dataset.readableMessage)) {
        this.observer.unobserve(node);
        this.watching.delete(node);
        this.visible.delete(node);
        this.cancel(node);
      }
    }
    for (const node of current) {
      if (!this.watching.has(node) && !this.reported.has(node.dataset.readableMessage)) {
        this.watching.add(node);
        this.observer.observe(node);
      }
    }
    // Retry a failed batch when the app next refreshes while it is in focus.
    this.scheduleSend();
  }

  onIntersect = (entries) => {
    for (const entry of entries) {
      const node = entry.target;
      if (!this.watching.has(node)) continue;
      if (entry.isIntersecting && entry.intersectionRatio >= 0.01) {
        this.visible.add(node);
        this.start(node);
      } else {
        this.visible.delete(node);
        this.cancel(node);
      }
    }
  };

  inForeground() {
    return document.visibilityState === 'visible' && document.hasFocus();
  }

  onFocusChange = (event) => {
    if (event.type !== 'blur' && this.inForeground()) {
      this.visible.forEach(node => this.start(node));
      this.scheduleSend();
    } else {
      this.timers.forEach((timer, node) => this.cancel(node));
    }
  };

  start(node) {
    const id = node.dataset.readableMessage;
    if (!this.inForeground() || this.timers.has(node) || this.pending.has(id) || this.reported.has(id)) return;
    this.timers.set(node, setTimeout(() => {
      this.timers.delete(node);
      if (!this.visible.has(node) || !this.inForeground()) return;
      this.pending.add(id);
      this.scheduleSend();
    }, VIEW_TIME));
  }

  cancel(node) {
    clearTimeout(this.timers.get(node));
    this.timers.delete(node);
  }

  scheduleSend() {
    if (this.closed || this.sending || this.sendTimer || !this.pending.size || !this.inForeground()) return;
    this.sendTimer = setTimeout(this.flush, 100);
  }

  flush = async () => {
    this.sendTimer = null;
    if (this.closed || !this.inForeground()) return;
    const ids = Array.from(this.pending).slice(0, 100);
    this.sending = true;
    try {
      if (await this.send(ids)) {
        ids.forEach(id => {
          this.pending.delete(id);
          this.reported.add(id);
        });
        this.sending = false;
        this.scheduleSend();
      }
    } finally {
      this.sending = false;
    }
  };

  disconnect() {
    this.closed = true;
    this.observer.disconnect();
    clearTimeout(this.sendTimer);
    this.timers.forEach((timer, node) => this.cancel(node));
    document.removeEventListener('visibilitychange', this.onFocusChange);
    window.removeEventListener('focus', this.onFocusChange);
    window.removeEventListener('blur', this.onFocusChange);
  }
}
