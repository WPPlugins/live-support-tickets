const DEFAULT_MAX_ATTEMPTS = 2;
const RETRY_DELAY_MS = 500;

const getGa4ConfigValue = (config, eventKey) => {
  const candidates = [
    config?.ga4,
    config?.gtagGa4,
    config?.gtagEvents,
    config?.analytics?.ga4,
    config?.analytics?.events,
    config?.gtag?.ga4,
  ];

  for (const candidate of candidates) {
    if (!candidate || typeof candidate !== "object") continue;

    if (Object.prototype.hasOwnProperty.call(candidate, eventKey)) {
      return candidate[eventKey];
    }

    if (
      candidate.events &&
      Object.prototype.hasOwnProperty.call(candidate.events, eventKey)
    ) {
      return candidate.events[eventKey];
    }
  }

  return undefined;
};

const usesDefaultGa4Events = (config) =>
  config?.ga4 === true ||
  config?.gtagGa4 === true ||
  config?.gtagEvents === true ||
  config?.analytics?.ga4 === true ||
  config?.analytics?.events === true;

const resolveGa4Event = (config, eventKey, defaultEventName, allowDefault) => {
  if (config?.ga4 === false || config?.ga4Enabled === false) return null;

  const configured = getGa4ConfigValue(config, eventKey);
  if (configured === false || configured === null || configured === "") return null;

  if (typeof configured === "string") {
    return { name: configured, params: {} };
  }

  if (configured && typeof configured === "object") {
    if (configured.enabled === false) return null;

    const name =
      configured.name ||
      configured.eventName ||
      configured.event_name ||
      defaultEventName;

    if (!name) return null;

    return {
      name,
      params: configured.params || configured.parameters || {},
    };
  }

  if (configured === undefined && !allowDefault && !usesDefaultGa4Events(config)) {
    return null;
  }

  if (configured === true || configured === undefined) {
    return defaultEventName ? { name: defaultEventName, params: {} } : null;
  }

  return null;
};

const buildTrackingEvents = ({
  config,
  eventKey,
  adsSendTo,
  adsParams = {},
  ga4Event,
  ga4Params = {},
}) => {
  const events = [];

  if (adsSendTo) {
    events.push({
      name: "conversion",
      params: {
        ...adsParams,
        send_to: adsSendTo,
      },
    });
  }

  const ga4 = resolveGa4Event(config, eventKey, ga4Event, Boolean(adsSendTo));
  if (ga4) {
    events.push({
      name: ga4.name,
      params: {
        ...ga4Params,
        ...ga4.params,
      },
    });
  }

  return events;
};

export const trackConfiguredSupportEvent = ({
  config = {},
  eventKey,
  adsSendTo,
  adsParams = {},
  ga4Event,
  ga4Params = {},
  attempt = 0,
  maxAttempts = DEFAULT_MAX_ATTEMPTS,
  devMode = false,
  logPrefix = "VideoWhisper/analytics",
  onSent,
}) => {
  const events = buildTrackingEvents({
    config,
    eventKey,
    adsSendTo,
    adsParams,
    ga4Event,
    ga4Params,
  });

  if (!events.length) return false;

  if (devMode) {
    console.log(logPrefix + " trackConfiguredSupportEvent:", eventKey, events, attempt);
  }

  if (typeof window !== "undefined" && typeof window.gtag === "function") {
    events.forEach((event) => window.gtag("event", event.name, event.params));

    if (devMode) {
      console.log(logPrefix + " trackConfiguredSupportEvent: SENT", eventKey, events);
    }

    if (typeof onSent === "function") onSent();
    return true;
  }

  if (attempt < maxAttempts) {
    setTimeout(
      () =>
        trackConfiguredSupportEvent({
          config,
          eventKey,
          adsSendTo,
          adsParams,
          ga4Event,
          ga4Params,
          attempt: attempt + 1,
          maxAttempts,
          devMode,
          logPrefix,
          onSent,
        }),
      RETRY_DELAY_MS
    );
    return false;
  }

  if (devMode) {
    console.error(
      logPrefix + " trackConfiguredSupportEvent: gtag not available after multiple attempts",
      maxAttempts
    );
  }

  return false;
};
