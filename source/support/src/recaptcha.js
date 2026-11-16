let recaptchaScriptPromise = null;

function hasRecaptchaConfigKey(config) {
  return !!config && Object.prototype.hasOwnProperty.call(config, "recaptcha");
}

function getRecaptchaScriptId(siteKey) {
  return `vws-google-recaptcha-v3-${siteKey}`;
}

export function getRecaptchaConfig(config) {
  if (!hasRecaptchaConfigKey(config)) {
    return undefined;
  }

  const recaptcha = config?.recaptcha;
  if (!recaptcha?.enabled || !recaptcha?.siteKey) {
    return null;
  }

  return recaptcha;
}

export function loadRecaptchaScript(siteKey) {
  if (typeof window === "undefined" || typeof document === "undefined") {
    return Promise.reject(new Error("Google reCAPTCHA is not available in this environment."));
  }

  if (window.grecaptcha?.execute) {
    return Promise.resolve(window.grecaptcha);
  }

  if (recaptchaScriptPromise) {
    return recaptchaScriptPromise;
  }

  recaptchaScriptPromise = new Promise((resolve, reject) => {
    const scriptId = getRecaptchaScriptId(siteKey);
    let script = document.getElementById(scriptId);

    const onReady = () => {
      if (window.grecaptcha?.ready) {
        window.grecaptcha.ready(() => resolve(window.grecaptcha));
        return;
      }

      reject(new Error("Google reCAPTCHA did not initialize correctly."));
    };

    const onError = () => {
      recaptchaScriptPromise = null;
      reject(new Error("Google reCAPTCHA could not load. Please allow Google scripts for this site and retry."));
    };

    if (!script) {
      script = document.createElement("script");
      script.id = scriptId;
      script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`;
      script.async = true;
      script.defer = true;
      script.addEventListener("load", onReady, { once: true });
      script.addEventListener("error", onError, { once: true });
      document.head.appendChild(script);
      return;
    }

    if (window.grecaptcha?.execute) {
      onReady();
      return;
    }

    script.addEventListener("load", onReady, { once: true });
    script.addEventListener("error", onError, { once: true });
  });

  return recaptchaScriptPromise;
}

export async function executeRecaptchaV3(config, actionOverride = "") {
  const recaptcha = getRecaptchaConfig(config);
  if (recaptcha === undefined) {
    throw new Error("Security configuration is outdated. Please reload the page and retry.");
  }

  if (!recaptcha) {
    return "";
  }

  const action = actionOverride || recaptcha.action || "contact_new";
  const grecaptcha = await loadRecaptchaScript(recaptcha.siteKey);

  return new Promise((resolve, reject) => {
    grecaptcha.ready(() => {
      grecaptcha
        .execute(recaptcha.siteKey, { action })
        .then((token) => {
          if (!token) {
            reject(new Error("Google reCAPTCHA returned an empty token. Please retry."));
            return;
          }

          resolve(token);
        })
        .catch(() => {
          reject(new Error("Google reCAPTCHA verification could not start. Please retry."));
        });
    });
  });
}