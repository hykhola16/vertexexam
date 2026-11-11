(() => {
  "use strict";
  const $ = (id) => document.getElementById(id),
    app = $("gsmApp"),
    progress = $("wizardProgress"),
    logoutButton = $("gsmLogout");
  function apiOrigin() {
    const configured = String(globalThis.VERTEX_API_ORIGIN || "").replace(
      /\/+$/,
      "",
    );
    if (configured) return configured;
    if (location.protocol === "http:" && location.port === "8080")
      return `http://${location.hostname}:8000`;
    return "";
  }
  const apiBase = apiOrigin() + "/api/v1/gsm",
    tokenKey = "vertex-gsm-supporter-token-v1";
  const S = {
    token: localStorage.getItem(tokenKey) || "",
    phone: "",
    draft: null,
    config: null,
    challenge: null,
    photo: null,
    photoTask: Promise.resolve(),
    photoError: null,
  };
  let blockRequest=0,villageRequest=0,statusRequest=0;
  const safe = (value) =>
    String(value ?? "").replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    );
  async function api(path, { method = "GET", body, auth = true } = {}) {
    const multipart = body instanceof FormData,
      headers = { Accept: "application/json" };
    if (auth && S.token) headers.Authorization = "Bearer " + S.token;
    if (body !== undefined && !multipart)
      headers["Content-Type"] = "application/json";
    const response = await fetch(apiBase + path, {
      method,
      headers,
      body:
        body === undefined
          ? undefined
          : multipart
            ? body
            : JSON.stringify(body),
      cache: "no-store",
      credentials: "omit",
    });
    const json = await response.json().catch(() => ({}));
    if (!response.ok || json.ok === false) {
      const detail = Object.values(json.errors || {})
        .flat()
        .join(" • ");
      throw Error(
        detail ||
          json.error ||
          json.message ||
          `Server error ${response.status}`,
      );
    }
    return json.data ?? json;
  }
  function setToken(value) {
    S.token = value || "";
    if (S.token) localStorage.setItem(tokenKey, S.token);
    else localStorage.removeItem(tokenKey);
    logoutButton.hidden = !S.token;
  }
  function notice(text, error = false, success = false) {
    const box = $("flowNotice");
    if (!box) return;
    box.hidden = false;
    box.textContent = text;
    box.className =
      "reg-status " + (error ? "error" : success ? "success" : "");
    box.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }
  function setView(view) {
    progress.hidden = view === "login" || view === "otp";
    progress.querySelectorAll("li").forEach((li) => {
      const order = ["location", "details", "payment", "dashboard"],
        current = order.indexOf(view),
        own = order.indexOf(li.dataset.progress);
      li.classList.toggle("active", own === current);
      li.classList.toggle("done", own < current);
    });
    const route = view === "dashboard" ? "/gsm/dashboard" : "/gsm/register";
    if (location.pathname !== route) history.pushState({ view }, "", route);
  }
  function shell(title, lead, content) {
    app.innerHTML = `<div class="wizard-screen">${title ? `<h2>${safe(title)}</h2>` : ""}${lead ? `<p class="wizard-lead">${safe(lead)}</p>` : ""}${content}<div id="flowNotice" class="reg-status" hidden aria-live="polite"></div></div>`;
  }
  function phoneMarkup() {
    return `<label>WhatsApp मोबाइल नंबर *<div class="phone-field"><span>+91</span><input name="phone" type="tel" inputmode="numeric" autocomplete="tel" pattern="[6-9][0-9]{9}" minlength="10" maxlength="10" placeholder="10 अंकों का नंबर" required></div></label>`;
  }
  function renderLogin() {
    setView("login");
    shell(
      "",
      "",
      `<form id="phoneForm" class="wizard-form">${phoneMarkup()}<button class="btn btn-green" type="submit">WhatsApp OTP भेजें →</button></form>`,
    );
    $("phoneForm").onsubmit = async (event) => {
      event.preventDefault();
      const button = event.submitter,
        phone = new FormData(event.currentTarget).get("phone");
      button.disabled = true;
      try {
        S.challenge = await api("/supporter/otp/start", {
          method: "POST",
          body: { phone },
          auth: false,
        });
        S.phone = phone;
        renderOtp();
        pollDelivery();
      } catch (error) {
        notice(error.message, true);
      } finally {
        button.disabled = false;
      }
    };
  }
  function renderOtp() {
    setView("otp");
    shell(
      "WhatsApp OTP सत्यापित करें",
      `+91 ${S.phone} पर भेजा गया 6 अंकों का OTP दर्ज करें।`,
      `<form id="otpForm" class="wizard-form"><label>6 अंकों का OTP *<input name="otp" class="otp-input" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label><button class="btn btn-green" type="submit">OTP सत्यापित करें →</button></form><div class="otp-actions"><button type="button" id="resendOtp">OTP दोबारा भेजें</button><button type="button" id="changePhone">नंबर बदलें</button></div>`,
    );
    $("otpForm").onsubmit = async (event) => {
      event.preventDefault();
      if (!S.challenge?.challenge_id) return renderLogin();
      const button = event.submitter;
      button.disabled = true;
      try {
        const result = await api("/supporter/otp/verify", {
          method: "POST",
          body: {
            challenge_id: S.challenge.challenge_id,
            otp: new FormData(event.currentTarget).get("otp"),
          },
          auth: false,
        });
        setToken(result.access_token);
        const session = await api("/supporter/session");
        S.phone = session.phone;
        S.draft = session.draft;
        await goTo(session.next_step);
        if (result.is_new)
          notice(
            "WhatsApp नंबर सत्यापित हुआ। नया GSM सहयोगी account बन गया है।",
            false,
            true,
          );
      } catch (error) {
        notice(error.message, true);
      } finally {
        button.disabled = false;
      }
    };
    $("changePhone").onclick = renderLogin;
    $("resendOtp").onclick = async () => {
      try {
        S.challenge = await api("/supporter/otp/resend", {
          method: "POST",
          body: { challenge_id: S.challenge.challenge_id },
          auth: false,
        });
        notice("नया OTP भेजने का अनुरोध स्वीकार हुआ।", false, true);
        pollDelivery();
      } catch (error) {
        notice(error.message, true);
      }
    };
  }
  async function pollDelivery() {
    if (!S.challenge?.challenge_id) return;
    for (let attempt = 0; attempt < 8; attempt++) {
      await new Promise((resolve) => setTimeout(resolve, 1500));
      if (!S.challenge) return;
      try {
        const state = await api("/supporter/otp/status", {
          method: "POST",
          body: { challenge_id: S.challenge.challenge_id },
          auth: false,
        });
        if (state.status === "accepted") {
          notice("OTP WhatsApp पर भेज दिया गया है।", false, true);
          return;
        }
        if (state.status === "failed") {
          notice(
            "WhatsApp OTP नहीं भेजा जा सका। MSG91 configuration जाँचें।",
            true,
          );
          return;
        }
      } catch {
        return;
      }
    }
  }
  async function ensureConfig() {
    if (!S.config) S.config = await api("/config", { auth: false });
    return S.config;
  }
  function comboMarkup(id, label, placeholder) {
    return `<label>${label} *<div class="searchable-select" id="${id}Combo"><input type="search" id="${id}Search" placeholder="${placeholder}" autocomplete="off" role="combobox" aria-expanded="false" required><input type="hidden" id="${id}" name="${id}_id"><div class="searchable-options" id="${id}Options" role="listbox" hidden></div></div></label>`;
  }
  function bindCombo(id, rows, onPick, { custom = false } = {}) {
    const input = $(id + "Search"),
      hidden = $(id),
      panel = $(id + "Options");
    let current = rows;
    const paint = () => {
      const needle = input.value.trim().toLocaleLowerCase("hi-IN"),
        filtered = needle
          ? current.filter((row) =>
              row.name.toLocaleLowerCase("hi-IN").includes(needle),
            )
          : current;
      panel.replaceChildren();
      for (const row of filtered) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "searchable-option";
        button.textContent = row.name;
        button.onclick = () => pick(row);
        panel.append(button);
      }
      if (custom) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "searchable-option searchable-option-custom";
        button.textContent = "＋ मेरा गाँव सूची में नहीं है";
        button.onclick = () =>
          pick({
            id: "custom",
            name: "मेरा गाँव सूची में नहीं है",
            custom: true,
          });
        panel.append(button);
      }
      if (!panel.children.length) {
        const empty = document.createElement("div");
        empty.className = "searchable-empty";
        empty.textContent = "कोई रिकॉर्ड नहीं मिला";
        panel.append(empty);
      }
      panel.hidden = false;
      input.setAttribute("aria-expanded", "true");
    };
    const pick = (row) => {
      input.value = row.name;
      hidden.value = row.custom ? "" : row.id;
      panel.hidden = true;
      input.setAttribute("aria-expanded", "false");
      input.setCustomValidity("");
      return onPick(row);
    };
    input.onfocus = paint;
    input.oninput = () => {
      hidden.value = "";
      paint();
    };
    input.onblur = () =>
      setTimeout(() => {
        panel.hidden = true;
        input.setAttribute("aria-expanded", "false");
      }, 180);
    return {
      setRows(rowsNew) {
        current = rowsNew;
        input.disabled = false;
        input.value = "";
        hidden.value = "";
      },
      select(row) {
        return row ? pick(row) : undefined;
      },
    };
  }
  async function renderLocation() {
    setView("location");
    shell(
      "1. अपना गाँव चुनें",
      "Haryana के verified District, Block और Village directory से अपना गाँव चुनें।",
      `<form id="locationForm" class="wizard-form"><div class="reg-grid"><label>State *<input value="Haryana" disabled></label>${comboMarkup("district", "District", "जिला खोजें या चुनें")}${comboMarkup("block", "Block", "पहले जिला चुनें")}${comboMarkup("village_group", "Village / Gram Panchayat Group", "पहले ब्लॉक चुनें")}<div id="customVillageWrap" class="custom-village-box full" hidden><label>गाँव का नाम *<input id="customVillageName" name="custom_village_name" minlength="2" maxlength="160" placeholder="अपने गाँव का सही नाम लिखें"></label></div></div><button class="btn btn-green" type="submit">आगे बढ़ें →</button></form>`,
    );
    let blocks = [],
      villages = [];
    const districts = await api("/districts", { auth: false });
    const villageCombo = bindCombo(
      "village_group",
      [],
      (row) => {
        $("customVillageWrap").hidden = !row.custom;
        $("customVillageName").required = !!row.custom;
      },
      { custom: true },
    );
    const blockCombo = bindCombo("block", [], async (row) => {
      const ticket=++villageRequest;
      const response = await api("/villages?block_id=" + encodeURIComponent(row.id), {
        auth: false,
      });
      if(ticket!==villageRequest)return;
      villages = response;
      villageCombo.setRows(villages);
    });
    const districtCombo = bindCombo("district", districts, async (row) => {
      const ticket=++blockRequest;
      const response = await api("/blocks?district_id=" + encodeURIComponent(row.id), {
        auth: false,
      });
      if(ticket!==blockRequest)return;
      blocks = response;
      blockCombo.setRows(blocks);
      villageRequest++;
      villages = [];
      villageCombo.setRows([]);
    });
    if (S.draft?.district_id) {
      const district = districts.find(
        (x) => Number(x.id) === Number(S.draft.district_id),
      );
      if (district) {
        await districtCombo.select(district);
        const block = blocks.find(
          (x) => Number(x.id) === Number(S.draft.block_id),
        );
        if (block) {
          await blockCombo.select(block);
          const village = villages.find(
            (x) => Number(x.id) === Number(S.draft.village_group_id),
          );
          if (village) await villageCombo.select(village);
          else if (S.draft.custom_village_name) {
            await villageCombo.select({
              custom: true,
              name: "मेरा गाँव सूची में नहीं है",
            });
            $("customVillageName").value = S.draft.custom_village_name;
          }
        }
      }
    }
    $("locationForm").onsubmit = async (event) => {
      event.preventDefault();
      const form = new FormData(event.currentTarget),
        payload = {
          district_id: Number(form.get("district_id")),
          block_id: Number(form.get("block_id")),
        },
        custom = String(form.get("custom_village_name") || "").trim(),
        group = Number(form.get("village_group_id"));
      if (!payload.district_id || !payload.block_id)
        return notice("जिला और ब्लॉक चुनना जरूरी है।", true);
      if (custom) payload.custom_village_name = custom;
      else if (group) payload.village_group_id = group;
      else return notice("सूची से गाँव चुनें या नया गाँव लिखें।", true);
      event.submitter.disabled = true;
      try {
        S.draft = await api("/supporter/draft/location", {
          method: "PUT",
          body: payload,
        });
        await renderDetails();
      } catch (error) {
        notice(error.message, true);
      } finally {
        event.submitter.disabled = false;
      }
    };
  }
  async function compressPhoto(file) {
    if (file.size > 50 * 1024 * 1024)
      throw Error("फोटो अधिकतम 50 MB तक हो सकती है।");
    if (file.size <= 3 * 1024 * 1024) return file;
    let bitmap = null,
      url = "";
    try {
      if (typeof createImageBitmap === "function")
        bitmap = await createImageBitmap(file, {
          imageOrientation: "from-image",
        });
      else {
        url = URL.createObjectURL(file);
        bitmap = await new Promise((resolve, reject) => {
          const image = new Image();
          image.onload = () => resolve(image);
          image.onerror = () => reject(Error("फोटो पढ़ी नहीं जा सकी।"));
          image.src = url;
        });
      }
      const width = bitmap.width || bitmap.naturalWidth,
        height = bitmap.height || bitmap.naturalHeight;
      let scale = Math.min(1, 2560 / Math.max(width, height));
      for (let sizeTry = 0; sizeTry < 6; sizeTry++) {
        const canvas = document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        const ctx = canvas.getContext("2d");
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        for (const quality of [0.9, 0.86, 0.82, 0.78, 0.74, 0.7]) {
          const blob = await new Promise((resolve) =>
            canvas.toBlob(resolve, "image/webp", quality),
          );
          if (blob && blob.size <= 2.9 * 1024 * 1024)
            return new File(
              [blob],
              (file.name.replace(/\.[^.]+$/, "") || "supporter") + ".webp",
              { type: "image/webp" },
            );
        }
        scale *= 0.82;
      }
      throw Error("फोटो को 3 MB से कम नहीं किया जा सका।");
    } finally {
      if (bitmap?.close) bitmap.close();
      if (url) URL.revokeObjectURL(url);
    }
  }
  async function renderDetails() {
    setView("details");
    shell(
      "2. सहयोगी का विवरण",
      "Verified WhatsApp नंबर बदला नहीं जा सकता। बाकी जानकारी पूरी करके draft सुरक्षित करें।",
      `<form id="detailsForm" class="wizard-form"><div class="reg-grid"><label>पूरा नाम *<input name="supporter_name" minlength="2" maxlength="160" autocomplete="name" placeholder="पूरा नाम" value="${safe(S.draft?.supporter_name || "")}" required></label><label>आपकी भूमिका *<select name="supporter_role" required><option value="">भूमिका चुनें</option>${[
        ["sarpanch", "सरपंच"],
        ["panch", "पंच"],
        ["gramvasi", "ग्रामवासी"],
        ["former_sarpanch", "पूर्व सरपंच"],
        ["nri", "NRI / प्रवासी ग्रामवासी"],
        ["other", "अन्य सहयोगी"],
      ]
        .map(
          ([value, label]) =>
            `<option value="${value}" ${S.draft?.supporter_role === value ? "selected" : ""}>${label}</option>`,
        )
        .join(
          "",
        )}</select></label><label>मोबाइल नंबर *<input value="${safe(S.phone)}" readonly class="verified-field"><small>✓ WhatsApp OTP verified</small></label><label>ईमेल (वैकल्पिक)<input name="email" type="email" maxlength="191" autocomplete="email" value="${safe(S.draft?.email || "")}" placeholder="name@example.com"></label></div><div class="supporter-photo-field"><label>अपनी फोटो अपलोड करें (वैकल्पिक)<input id="supporterPhoto" name="supporter_photo" type="file" accept="image/jpeg,image/png,image/webp"></label><div class="supporter-photo-preview"><img id="photoPreview" alt="फोटो preview" hidden><div><strong id="photoName">${S.draft?.has_photo ? "पहले सुरक्षित की गई फोटो उपलब्ध है" : "कोई फोटो नहीं चुनी गई"}</strong></div></div></div><div class="wizard-actions"><button type="button" class="btn btn-outline" id="backLocation">← गाँव बदलें</button><button class="btn btn-green" type="submit">जानकारी सुरक्षित करें और आगे बढ़ें →</button></div></form>`,
    );
    $("backLocation").onclick = renderLocation;
    let previewUrl = "";
    $("supporterPhoto").onchange = (event) => {
      const file = event.target.files?.[0];
      S.photo = null;
      S.photoError = null;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      if (!file) return;
      const name = $("photoName");
      name.textContent = "फोटो compress हो रही है…";
      S.photoTask = compressPhoto(file)
        .then((processed) => {
          S.photo = processed;
          previewUrl = URL.createObjectURL(processed);
          $("photoPreview").src = previewUrl;
          $("photoPreview").hidden = false;
          name.textContent = `${file.name} · ${(file.size / 1048576).toFixed(1)} MB → ${(processed.size / 1048576).toFixed(1)} MB`;
        })
        .catch((error) => {
          S.photoError = error;
          notice(error.message, true);
        });
    };
    $("detailsForm").onsubmit = async (event) => {
      event.preventDefault();
      await S.photoTask;
      if (S.photoError) return notice(S.photoError.message, true);
      const data = new FormData(event.currentTarget);
      if (S.photo) data.set("supporter_photo", S.photo, S.photo.name);
      else data.delete("supporter_photo");
      event.submitter.disabled = true;
      try {
        S.draft = await api("/supporter/draft/details", {
          method: "POST",
          body: data,
        });
        await renderPayment();
      } catch (error) {
        notice(error.message, true);
      } finally {
        event.submitter.disabled = false;
      }
    };
  }
  async function cashfreeSdk() {
    if (typeof globalThis.Cashfree === "function") return globalThis.Cashfree;
    await new Promise((resolve, reject) => {
      const script = document.createElement("script");
      script.src = "https://sdk.cashfree.com/js/v3/cashfree.js";
      script.onload = resolve;
      script.onerror = () => reject(Error("Cashfree checkout लोड नहीं हुआ।"));
      document.head.append(script);
    });
    return globalThis.Cashfree;
  }
  async function launchCheckout(id) {
    const order = await api(
        `/supporter/contributions/${encodeURIComponent(id)}/checkout`,
        { method: "POST", body: {} },
      ),
      Cashfree = await cashfreeSdk(),
      client = Cashfree({
        mode: order.environment === "production" ? "production" : "sandbox",
      }),
      result = await client.checkout({
        paymentSessionId: order.payment_session_id,
        redirectTarget: "_modal",
      });
    if (result?.error)
      throw Error(
        "Payment पूरा नहीं हुआ। Dashboard से दोबारा प्रयास कर सकते हैं।",
      );
    const status = await api(
      `/supporter/contributions/${encodeURIComponent(id)}/status`,
      { method: "POST", body: {} },
    );
    if (status.status === "paid") {
      await renderDashboard();
      notice(
        "Cashfree payment verified. आपके downloads तैयार हैं।",
        false,
        true,
      );
    } else
      notice(
        "Payment अभी verified नहीं है। थोड़ी देर बाद स्थिति फिर जाँचें।",
        true,
      );
  }
  async function renderPayment() {
    setView("payment");
    const config = await ensureConfig(),
      minimum = Math.ceil(config.annual_fee_paise / 100),
      amount = Math.max(
        minimum,
        Number(S.draft?.amount_paise || 0) / 100 || minimum,
      );
    shell(
      "3. वार्षिक ग्राम सेवा शुल्क",
      "Payment से पहले मिलने वाली सुविधाएँ और कुल राशि ध्यान से देखें।",
      `<section class="gsm-benefits"><h3>आपके सहयोग से</h3><ul><li><strong>गाँवों के युवाओं को</strong> निःशुल्क डिजिटल परीक्षा तैयारी का अवसर उपलब्ध होगा।</li><li class="per-youth-highlight">अगर आपके गाँव में 200+ युवा तैयारी करते हैं, तो यह केवल <strong>लगभग ₹7 प्रति युवा सालाना</strong> है—यानी एक कप चाय से भी कम।</li><li>आपको <strong>ग्राम शिक्षा गौरव सम्मान</strong> और Digital सम्मान-पत्र मिलेगा।</li><li>गाँव के मुख्य स्थान पर लगाने हेतु आपके नाम और अनुमति होने पर photo के साथ <strong>Digital Banner</strong> मिलेगा।</li><li><strong>आपके शिक्षा सहयोग को गाँव में सम्मानपूर्वक प्रदर्शित किया जाएगा।</strong></li></ul></section><form id="paymentForm" class="wizard-form"><div class="amount-entry"><label>कुल भुगतान राशि (₹)<input id="amountRupees" name="amount_rupees" type="number" min="${minimum}" max="500000" step="1" value="${amount}" required></label><div class="amount-quick-actions"><button type="button" data-add="500">+ ₹500</button><button type="button" data-add="1000">+ ₹1,000</button></div></div><p class="reg-status">न्यूनतम वार्षिक गाँव सेवा शुल्क: ₹${minimum.toLocaleString("en-IN")} · आप अधिक राशि भी चुन सकते हैं।</p><label class="check-row"><input type="checkbox" name="public_recognition_consent" value="1"><span>मेरे नाम व गाँव को सार्वजनिक सहयोगी सूची में दिखाने की अनुमति देता/देती हूँ। (वैकल्पिक)</span></label>${S.draft?.has_photo ? '<label class="check-row"><input type="checkbox" name="banner_photo_consent" value="1"><span>मैं अपनी अपलोड की गई फोटो को मेरे Digital Banner में उपयोग करने की अनुमति देता/देती हूँ।</span></label>' : ""}<label class="check-row"><input type="checkbox" name="agree" value="1" required><span>मैं पुष्टि करता/करती हूँ कि जानकारी सही है और मैंने <a href="/terms" target="_blank">Terms</a>, <a href="/privacy" target="_blank">Privacy</a>, <a href="/refunds" target="_blank">Refund Policy</a> और <a href="/delivery" target="_blank">Digital Delivery</a> पढ़ी हैं।</span></label><div class="wizard-actions"><button type="button" class="btn btn-outline" id="backDetails">← विवरण</button><button class="btn btn-green" type="submit">पंजीकरण पूरा करें और भुगतान करें →</button></div></form>`,
    );
    document.querySelectorAll("[data-add]").forEach(
      (button) =>
        (button.onclick = () => {
          $("amountRupees").value = String(
            Math.max(minimum, Number($("amountRupees").value) || minimum) +
              Number(button.dataset.add),
          );
        }),
    );
    $("backDetails").onclick = () =>
      S.draft?.contribution_id
        ? notice(
            "Payment शुरू होने के बाद विवरण locked है। सहायता के लिए Admin से संपर्क करें।",
            true,
          )
        : renderDetails();
    $("paymentForm").onsubmit = async (event) => {
      event.preventDefault();
      const data = Object.fromEntries(new FormData(event.currentTarget));
      data.amount_rupees = Number(data.amount_rupees);
      data.public_recognition_consent = data.public_recognition_consent === "1";
      data.banner_photo_consent = data.banner_photo_consent === "1";
      data.agree = data.agree === "1";
      event.submitter.disabled = true;
      try {
        let id = S.draft?.contribution_id;
        if (!id) {
          const created = await api("/supporter/draft/complete", {
            method: "POST",
            body: data,
          });
          id = created.registration_id;
          const session = await api("/supporter/session");
          S.draft = session.draft;
        }
        await launchCheckout(id);
      } catch (error) {
        notice(error.message, true);
      } finally {
        event.submitter.disabled = false;
      }
    };
  }
  async function svgJpeg(svgBlob, id, options) {
    const source = await svgBlob.text(),
      assetId = source.match(/GSM-[0-9]+/)?.[0] || id,
      svgUrl = URL.createObjectURL(
        new Blob([source], { type: "image/svg+xml;charset=utf-8" }),
      );
    try {
      const image = await new Promise((resolve, reject) => {
        const element = new Image();
        element.onload = () => resolve(element);
        element.onerror = () => reject(Error(options.error));
        element.src = svgUrl;
      });
      const canvas = document.createElement("canvas");
      canvas.width = options.width;
      canvas.height = options.height;
      const context = canvas.getContext("2d");
      context.fillStyle = "#fff";
      context.fillRect(0, 0, canvas.width, canvas.height);
      context.imageSmoothingEnabled = true;
      context.imageSmoothingQuality = "high";
      context.drawImage(image, 0, 0, canvas.width, canvas.height);
      const jpeg = await new Promise((resolve) =>
        canvas.toBlob(resolve, "image/jpeg", 0.96),
      );
      if (!jpeg) throw Error(options.error);
      return { blob: jpeg, filename: `${options.prefix}-${assetId}.jpg` };
    } finally {
      URL.revokeObjectURL(svgUrl);
    }
  }
  async function downloadSecure(id, kind) {
    try {
      const response = await fetch(
        `${apiBase}/supporter/contributions/${encodeURIComponent(id)}/${kind}`,
        { headers: { Authorization: "Bearer " + S.token }, cache: "no-store" },
      );
      if (!response.ok) throw Error("Download उपलब्ध नहीं है।");
      let blob = await response.blob(),
        filename =
          kind === "receipt"
            ? `gsm-payment-receipt-${id}.html`
            : `gsm-${kind}-${id}.svg`;
      if (kind === "certificate") {
        const converted = await svgJpeg(blob, id, {
          width: 2400,
          height: 1680,
          prefix: "gsm-samman-patra",
          error: "सम्मान-पत्र की JPG तैयार नहीं हो सकी।",
        });
        blob = converted.blob;
        filename = converted.filename;
      }
      if (kind === "banner") {
        const converted = await svgJpeg(blob, id, {
          width: 2400,
          height: 1200,
          prefix: "gsm-digital-banner",
          error: "Digital Banner की JPG तैयार नहीं हो सकी।",
        });
        blob = converted.blob;
        filename = converted.filename;
      }
      const url = URL.createObjectURL(blob),
        link = document.createElement("a");
      link.href = url;
      link.download = filename;
      document.body.append(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 10000);
    } catch (error) {
      notice(error.message, true);
    }
  }
  async function renderDashboard() {
    setView("dashboard");
    const data = await api("/supporter/dashboard");
    S.phone = data.phone;
    S.draft = data.draft;
    const rows = data.contributions || [];
    shell(
      "GSM सहयोगी Dashboard",
      `Verified WhatsApp: +91 ${S.phone}`,
      `<div class="dashboard-summary"><div><span>कुल पंजीकरण</span><strong>${rows.length}</strong></div><div><span>Verified Paid</span><strong>${rows.filter((x) => x.status === "paid").length}</strong></div></div>${rows.length ? `<div class="supporter-contributions">${rows.map((row) => `<article class="contribution-card"><div><span class="status-badge ${safe(row.status)}">${safe(row.status)}</span><h3>${safe(row.village)}</h3><p>${safe(row.supporter_name)} · ₹${Number(row.amount_paise / 100).toLocaleString("en-IN")}</p><small>${safe(row.paid_at || row.created_at)}</small></div><div class="download-actions">${row.status === "paid" ? `<button data-download="receipt" data-id="${row.id}">Payment Receipt</button><button data-download="certificate" data-id="${row.id}">सम्मान-पत्र</button><button data-download="banner" data-id="${row.id}">Digital Banner</button>` : `<button data-pay="${row.id}">भुगतान जारी रखें</button><button data-status="${row.id}">Status जाँचें</button>`}</div></article>`).join("")}</div>` : '<div class="empty-dashboard"><h3>अभी कोई भुगतान पंजीकरण नहीं है</h3><p>अपना गाँव और विवरण पूरा करके सहयोग शुरू करें।</p><button class="btn btn-green" id="startRegistration">पंजीकरण शुरू करें →</button></div>'}`,
    );
    document
      .querySelectorAll("[data-download]")
      .forEach(
        (button) =>
          (button.onclick = () =>
            downloadSecure(button.dataset.id, button.dataset.download)),
      );
    document.querySelectorAll("[data-pay]").forEach(
      (button) =>
        (button.onclick = async () => {
          try {
            await launchCheckout(button.dataset.pay);
          } catch (error) {
            notice(error.message, true);
          }
        }),
    );
    document.querySelectorAll("[data-status]").forEach(
      (button) =>
        (button.onclick = async () => {
          const ticket=++statusRequest;
          try {
            const status = await api(
              `/supporter/contributions/${button.dataset.status}/status`,
              { method: "POST", body: {} },
            );
            if(ticket!==statusRequest)return;
            if (status.status === "paid") await renderDashboard();
            else notice("Payment status: " + status.status);
          } catch (error) {
            if(ticket===statusRequest)notice(error.message, true);
          }
        }),
    );
    if ($("startRegistration")) $("startRegistration").onclick = renderLocation;
  }
  async function goTo(step) {
    if (step === "details") return renderDetails();
    if (step === "payment") return renderPayment();
    if (step === "dashboard") return renderDashboard();
    return renderLocation();
  }
  logoutButton.onclick = async () => {
    try {
      await api("/supporter/logout", { method: "POST", body: {} });
    } catch {}
    setToken("");
    S.draft = null;
    S.phone = "";
    renderLogin();
  };
  window.onpopstate = () => {
    if (location.pathname === "/gsm/dashboard" && S.token)
      renderDashboard().catch(() => {});
  };
  async function boot() {
    if (!S.token) return renderLogin();
    try {
      const session = await api("/supporter/session");
      S.phone = session.phone;
      S.draft = session.draft;
      await goTo(
        location.pathname === "/gsm/dashboard"
          ? "dashboard"
          : session.next_step,
      );
    } catch {
      setToken("");
      renderLogin();
    }
  }
  boot();
})();
