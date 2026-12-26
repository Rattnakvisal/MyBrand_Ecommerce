/* ==========================
   Delivery Location Picker (GPS + Interactive Map + Place Search)
   Proxy: /MyBrand_Ecommerce/ajax/reverse_geocode.php
   - One-time GPS with automatic high-accuracy -> standard-accuracy fallback
   - Interactive Leaflet map (click anywhere or drag pin to refine exact house/gate)
   - Place search autocomplete (Cambodia-first via Nominatim proxy)
   - Optional real-time tracking mode with Stop button
========================== */

(() => {
  "use strict";

  const PROXY_URL = "/MyBrand_Ecommerce/ajax/reverse_geocode.php";
  // Default map center: Phnom Penh, Cambodia
  const DEFAULT_LAT = 11.5564;
  const DEFAULT_LNG = 104.9282;

  const loc = {
    btn: null,
    liveBtn: null,
    stopBtn: null,
    searchInput: null,
    searchBtn: null,
    searchResults: null,
    status: null,
    coordsWrap: null,
    coordsText: null,
    mapsLink: null,
    lat: null,
    lng: null,
    address: null,
    city: null,
    country: null,

    map: null,
    marker: null,
    accuracyCircle: null,
    watchId: null,
    lastGeocodeAt: 0,
    lastLatLngKey: "",
    geocodeAbort: null,
    searchTimer: null,
  };

  /* ---------- UI helpers ---------- */
  function setLocStatus(text, type = "info") {
    if (!loc.status) return;
    loc.status.textContent = text || "";
    loc.status.className =
      "text-xs " +
      (type === "error"
        ? "text-rose-600 font-medium"
        : type === "success"
          ? "text-emerald-700 font-medium"
          : "text-gray-500");
  }

  function setLocBtnLoading(isLoading, label = "Use My GPS") {
    if (!loc.btn) return;
    loc.btn.disabled = isLoading;
    loc.btn.classList.toggle("opacity-60", isLoading);
    loc.btn.classList.toggle("cursor-not-allowed", isLoading);
    loc.btn.innerHTML = isLoading
      ? `<i class="fas fa-circle-notch animate-spin mr-1.5"></i> Locating...`
      : `<i class="fas fa-location-crosshairs mr-1.5"></i> ${label}`;
  }

  function setLiveModeUI(active) {
    loc.liveBtn?.classList.toggle("hidden", active);
    loc.stopBtn?.classList.toggle("hidden", !active);
    if (loc.stopBtn) loc.stopBtn.disabled = !active;
  }

  function updateCoordsDisplay(lat, lng, accuracy = null) {
    if (loc.lat) loc.lat.value = lat.toFixed(7);
    if (loc.lng) loc.lng.value = lng.toFixed(7);

    if (loc.coordsWrap && loc.coordsText && loc.mapsLink) {
      loc.coordsWrap.classList.remove("hidden");
      loc.coordsWrap.classList.add("flex");
      const accText =
        typeof accuracy === "number" && Number.isFinite(accuracy)
          ? ` (±${Math.round(accuracy)}m)`
          : "";
      loc.coordsText.textContent = `${lat.toFixed(5)}, ${lng.toFixed(5)}${accText}`;
      loc.mapsLink.href = `https://www.google.com/maps?q=${encodeURIComponent(
        `${lat.toFixed(6)},${lng.toFixed(6)}`,
      )}`;
    }
  }

  /* ---------- Security check ---------- */
  function ensureSecureContext() {
    const isLocalhost =
      location.hostname === "localhost" ||
      location.hostname === "127.0.0.1" ||
      location.hostname === "::1";

    if (location.protocol !== "https:" && !isLocalhost) {
      throw new Error(
        "GPS requires HTTPS. You can still search or click on the map to pin your location.",
      );
    }
  }

  /* ---------- Map (Leaflet + OpenStreetMap) ---------- */
  function initMap() {
    const mapEl = document.getElementById("checkoutMap");
    if (!mapEl || typeof window.L === "undefined") return;

    const initialLat = parseFloat(loc.lat?.value || "");
    const initialLng = parseFloat(loc.lng?.value || "");
    const hasInitial = Number.isFinite(initialLat) && Number.isFinite(initialLng);

    const startLat = hasInitial ? initialLat : DEFAULT_LAT;
    const startLng = hasInitial ? initialLng : DEFAULT_LNG;

    loc.map = L.map(mapEl, { zoomControl: true }).setView(
      [startLat, startLng],
      hasInitial ? 16 : 12,
    );

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
      maxZoom: 19,
      attribution: "&copy; OpenStreetMap contributors",
    }).addTo(loc.map);

    if (hasInitial) {
      placePin(startLat, startLng, false);
      updateCoordsDisplay(startLat, startLng);
    }

    // Clicking anywhere on the map pins that location and fills the address
    loc.map.on("click", (ev) => {
      if (loc.watchId !== null) stopRealtimeLocation(false);
      const { lat, lng } = ev.latlng;
      placePin(lat, lng, true);
      applyLocationFromCoords(lat, lng, null, true);
    });
  }

  function placePin(lat, lng, pan = true, accuracy = null) {
    if (!loc.map || typeof window.L === "undefined") return;

    if (!loc.marker) {
      loc.marker = L.marker([lat, lng], { draggable: true }).addTo(loc.map);
      loc.marker.bindTooltip("Drag to adjust delivery pin", { direction: "top" });

      loc.marker.on("dragend", () => {
        if (loc.watchId !== null) stopRealtimeLocation(false);
        const pos = loc.marker.getLatLng();
        applyLocationFromCoords(pos.lat, pos.lng, null, true);
      });
    } else {
      loc.marker.setLatLng([lat, lng]);
    }

    // Show optional GPS accuracy ring
    if (loc.accuracyCircle) {
      loc.map.removeLayer(loc.accuracyCircle);
      loc.accuracyCircle = null;
    }
    if (typeof accuracy === "number" && accuracy > 15 && accuracy < 3000) {
      loc.accuracyCircle = L.circle([lat, lng], {
        radius: accuracy,
        color: "#2563eb",
        fillColor: "#3b82f6",
        fillOpacity: 0.12,
        weight: 1,
      }).addTo(loc.map);
    }

    if (pan) {
      const targetZoom = Math.max(loc.map.getZoom(), 16);
      loc.map.setView([lat, lng], targetZoom, { animate: true });
    }
  }

  /* ---------- GPS with automatic fallback ---------- */
  function requestPosition(options) {
    return new Promise((resolve, reject) => {
      if (!navigator.geolocation) {
        return reject(new Error("Browser geolocation is not supported."));
      }
      navigator.geolocation.getCurrentPosition(resolve, reject, options);
    });
  }

  async function getBestGPSPosition() {
    try {
      // Attempt high-accuracy GPS first (mobile / devices with GPS chip)
      return await requestPosition({
        enableHighAccuracy: true,
        timeout: 10000,
        maximumAge: 15000,
      });
    } catch (err) {
      // If user explicitly denied permission, don't retry
      if (err && err.code === 1) throw err;

      // Fallback to standard Wi-Fi / network accuracy (much more reliable on Windows desktop browsers)
      return await requestPosition({
        enableHighAccuracy: false,
        timeout: 12000,
        maximumAge: 60000,
      });
    }
  }

  /* ---------- Reverse geocode & place search ---------- */
  async function reverseGeocode(lat, lng) {
    if (loc.geocodeAbort) loc.geocodeAbort.abort();
    loc.geocodeAbort = new AbortController();

    const url = `${PROXY_URL}?lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&lang=en`;
    const res = await fetch(url, {
      method: "GET",
      headers: { Accept: "application/json" },
      credentials: "same-origin",
      signal: loc.geocodeAbort.signal,
    });

    if (!res.ok) {
      throw new Error(`Address lookup failed (HTTP ${res.status})`);
    }
    const data = await res.json();
    if (!data || data.error) {
      throw new Error(data?.error || "Address lookup returned empty data.");
    }
    return data;
  }

  async function searchPlaces(query) {
    const url = `${PROXY_URL}?q=${encodeURIComponent(query)}&lang=en`;
    const res = await fetch(url, {
      method: "GET",
      headers: { Accept: "application/json" },
      credentials: "same-origin",
    });
    if (!res.ok) throw new Error(`Search failed (HTTP ${res.status})`);
    const data = await res.json();
    return Array.isArray(data?.results) ? data.results : [];
  }

  /* Cambodia-aware address parser:
     - City = province / capital (e.g. Phnom Penh, Siem Reap)
     - Address = house + road + sangkat/commune + khan/district
     - forceOverwrite = true when user explicitly clicked GPS, map pin, or search result
  */
  function fillFromNominatim(data, forceOverwrite = true) {
    const a = data?.address || {};
    const country = a.country || "";

    const province =
      a.state || a.province || a.region || a.state_district || "";

    const district =
      a.city_district || a.county || a.municipality || a.town || a.city || "";

    const commune =
      a.suburb || a.neighbourhood || a.quarter || a.village || a.hamlet || a.locality || "";

    const road = a.road || a.residential || a.pedestrian || a.amenity || a.building || "";
    const house = a.house_number || "";

    const line1 = [house, road].filter(Boolean).join(" ").trim();
    // Avoid repeating the same name if district === province (e.g. Phnom Penh)
    const cleanDistrict =
      district && province && district.toLowerCase() === province.toLowerCase()
        ? ""
        : district;
    const line2 = [commune, cleanDistrict].filter(Boolean).join(", ").trim();

    let finalAddress = [line1, line2].filter(Boolean).join(", ").trim();
    let city = province || a.city || a.town || a.village || a.municipality || a.county || "";

    if ((!finalAddress || !city) && data?.display_name) {
      const parts = String(data.display_name)
        .split(",")
        .map((x) => x.trim())
        .filter(Boolean);

      if (!finalAddress) finalAddress = parts.slice(0, 3).join(", ");
      if (!city && parts.length >= 2) city = parts[parts.length - 2] || "";
      if (
        city &&
        country &&
        city.toLowerCase() === country.toLowerCase() &&
        parts.length >= 3
      ) {
        city = parts[parts.length - 3] || "";
      }
    }

    if (loc.address && finalAddress && (forceOverwrite || !loc.address.value.trim())) {
      loc.address.value = finalAddress;
    }
    if (loc.city && city && (forceOverwrite || !loc.city.value.trim())) {
      loc.city.value = city;
    }
    if (loc.country && country && (forceOverwrite || !loc.country.value.trim())) {
      loc.country.value = country;
    }
  }

  async function applyLocationFromCoords(lat, lng, accuracy = null, forceOverwrite = true) {
    updateCoordsDisplay(lat, lng, accuracy);
    setLocStatus("Fetching street address for pinned location...", "info");

    try {
      const data = await reverseGeocode(lat, lng);
      fillFromNominatim(data, forceOverwrite);
      setLocStatus(
        "Location pinned & address filled. Drag the pin or edit fields if needed.",
        "success",
      );
    } catch (err) {
      if (err?.name === "AbortError") return;
      setLocStatus(
        "Pin coordinates saved! Address lookup unavailable — please type your street manually.",
        "error",
      );
    }
  }

  /* ---------- Errors ---------- */
  function handleGeoError(err) {
    const code = err?.code;
    if (code === 1) {
      setLocStatus(
        "GPS permission denied. Allow location in browser, or click/search on the map below.",
        "error",
      );
    } else if (code === 2) {
      setLocStatus(
        "GPS unavailable on this device. Search your place or click directly on the map below.",
        "error",
      );
    } else if (code === 3) {
      setLocStatus(
        "GPS timed out. Try again, or click directly on the map to pin your address.",
        "error",
      );
    } else {
      setLocStatus(
        err?.message || "Could not detect GPS. Click the map to set your delivery pin.",
        "error",
      );
    }
  }

  /* ---------- One-time GPS ---------- */
  async function useMyLocationOnce() {
    if (loc.watchId !== null) stopRealtimeLocation(false);

    try {
      ensureSecureContext();
      setLocBtnLoading(true);
      setLocStatus("Detecting your current GPS location...");

      const pos = await getBestGPSPosition();
      const lat = pos.coords.latitude;
      const lng = pos.coords.longitude;
      const acc = pos.coords.accuracy;

      placePin(lat, lng, true, acc);
      await applyLocationFromCoords(lat, lng, acc, true);
    } catch (err) {
      handleGeoError(err);
    } finally {
      setLocBtnLoading(false);
    }
  }

  /* ---------- Optional Real-time Tracking ---------- */
  function shouldGeocodeNow(lat, lng) {
    const now = Date.now();
    if (now - loc.lastGeocodeAt < 4000) return false;
    const key = `${lat.toFixed(4)},${lng.toFixed(4)}`;
    if (key === loc.lastLatLngKey) return false;
    loc.lastGeocodeAt = now;
    loc.lastLatLngKey = key;
    return true;
  }

  function startRealtimeLocation() {
    try {
      ensureSecureContext();
      if (!navigator.geolocation) {
        throw new Error("Geolocation is not supported by your browser.");
      }
      if (loc.watchId !== null) return;

      setLiveModeUI(true);
      setLocStatus("Starting live GPS tracking...", "info");

      loc.watchId = navigator.geolocation.watchPosition(
        async (pos) => {
          const lat = pos.coords.latitude;
          const lng = pos.coords.longitude;
          const acc = pos.coords.accuracy;

          placePin(lat, lng, true, acc);
          updateCoordsDisplay(lat, lng, acc);

          if (!shouldGeocodeNow(lat, lng)) {
            setLocStatus("Live tracking active — moving with your GPS.", "info");
            return;
          }

          await applyLocationFromCoords(lat, lng, acc, true);
        },
        (err) => {
          handleGeoError(err);
          stopRealtimeLocation(false);
        },
        { enableHighAccuracy: true, timeout: 20000, maximumAge: 5000 },
      );
    } catch (err) {
      handleGeoError(err);
      stopRealtimeLocation(false);
    }
  }

  function stopRealtimeLocation(showMsg = true) {
    if (loc.watchId !== null && navigator.geolocation) {
      navigator.geolocation.clearWatch(loc.watchId);
    }
    loc.watchId = null;
    setLiveModeUI(false);
    if (showMsg) setLocStatus("Live tracking stopped. Pin position is kept.", "info");
  }

  /* ---------- Search dropdown ---------- */
  function escHtml(s) {
    return String(s ?? "")
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;");
  }

  function hideSearchResults() {
    loc.searchResults?.classList.add("hidden");
  }

  async function runPlaceSearch() {
    const q = (loc.searchInput?.value || "").trim();
    if (q.length < 2) {
      hideSearchResults();
      return;
    }

    if (loc.searchResults) {
      loc.searchResults.innerHTML = `<div class="px-4 py-3 text-xs text-gray-500"><i class="fas fa-circle-notch animate-spin mr-1.5"></i>Searching "${escHtml(q)}"...</div>`;
      loc.searchResults.classList.remove("hidden");
    }

    try {
      const results = await searchPlaces(q);
      if (!loc.searchResults) return;

      if (results.length === 0) {
        loc.searchResults.innerHTML = `<div class="px-4 py-3 text-xs text-gray-500">No matching place found. Try a broader area or click the map.</div>`;
        return;
      }

      loc.searchResults.innerHTML = results
        .map(
          (r, idx) => `
          <button type="button" data-idx="${idx}"
            class="loc-search-item w-full text-left px-4 py-2.5 hover:bg-blue-50 transition flex items-start gap-2.5">
            <i class="fas fa-map-marker-alt text-rose-500 mt-1 shrink-0 text-xs"></i>
            <span class="text-xs text-gray-800 leading-snug">${escHtml(r.display_name)}</span>
          </button>`,
        )
        .join("");

      loc.searchResults.querySelectorAll(".loc-search-item").forEach((btn) => {
        btn.addEventListener("click", () => {
          const item = results[Number(btn.dataset.idx)];
          if (!item) return;
          if (loc.watchId !== null) stopRealtimeLocation(false);
          hideSearchResults();
          if (loc.searchInput) loc.searchInput.value = item.display_name;

          placePin(item.lat, item.lon, true);
          updateCoordsDisplay(item.lat, item.lon);
          fillFromNominatim(item, true);
          setLocStatus(
            "Selected place pinned! Drag the marker if you need to fine-tune.",
            "success",
          );
        });
      });
    } catch (err) {
      if (loc.searchResults) {
        loc.searchResults.innerHTML = `<div class="px-4 py-3 text-xs text-rose-600">${escHtml(err?.message || "Search failed.")}</div>`;
      }
    }
  }

  /* ---------- Init ---------- */
  document.addEventListener("DOMContentLoaded", () => {
    loc.btn           = document.getElementById("btnUseLocation");
    loc.liveBtn       = document.getElementById("btnLiveTrack");
    loc.stopBtn       = document.getElementById("btnStopLocation");
    loc.searchInput   = document.getElementById("locationSearchInput");
    loc.searchBtn     = document.getElementById("btnSearchLocation");
    loc.searchResults = document.getElementById("locationSearchResults");
    loc.status        = document.getElementById("locStatus");
    loc.coordsWrap    = document.getElementById("locCoordsWrap");
    loc.coordsText    = document.getElementById("locCoordsText");
    loc.mapsLink      = document.getElementById("locGoogleMapsLink");
    loc.lat           = document.getElementById("lat");
    loc.lng           = document.getElementById("lng");
    loc.address       = document.getElementById("address");
    loc.city          = document.getElementById("city");
    loc.country       = document.getElementById("country");

    initMap();

    loc.btn?.addEventListener("click", useMyLocationOnce);
    loc.liveBtn?.addEventListener("click", startRealtimeLocation);
    loc.stopBtn?.addEventListener("click", () => stopRealtimeLocation(true));

    loc.searchBtn?.addEventListener("click", runPlaceSearch);
    loc.searchInput?.addEventListener("keydown", (ev) => {
      if (ev.key === "Enter") {
        ev.preventDefault();
        runPlaceSearch();
      }
    });
    loc.searchInput?.addEventListener("input", () => {
      clearTimeout(loc.searchTimer);
      const q = (loc.searchInput.value || "").trim();
      if (q.length < 2) {
        hideSearchResults();
        return;
      }
      loc.searchTimer = setTimeout(runPlaceSearch, 450);
    });

    document.addEventListener("click", (ev) => {
      if (
        !ev.target.closest("#locationSearchResults") &&
        !ev.target.closest("#locationSearchInput") &&
        !ev.target.closest("#btnSearchLocation")
      ) {
        hideSearchResults();
      }
    });

    if (loc.lat?.value && loc.lng?.value) {
      setLocStatus("Saved GPS location loaded on map.", "success");
    }
  });
})();
