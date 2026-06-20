const notificationButton = document.querySelector("#notification-btn");
notificationButton.addEventListener("click", showNotifications);
const SEEN_ALERTS_KEY = "homeiq_seen_alerts_signature";
const internetStatusElement = document.querySelector("#internet-status");
const kitchenPanelStatusElement = document.querySelector("#kitchen-panel-status");

function refreshInternetStatus() {
  if (!internetStatusElement) {
    return;
  }

  const isOnline = navigator.onLine;
  internetStatusElement.textContent = `Internet: ${isOnline ? "Online" : "Offline"}`;
}

function buildAlertsSignature(alerts) {
  if (!Array.isArray(alerts) || alerts.length === 0) {
    return "";
  }

  const codes = alerts
        .map((alert) => {
      const code = String(alert && alert.code ? alert.code : "").trim();
      const message = String(alert && alert.message ? alert.message : "").trim();
      return `${code}::${message}`;
    })
    .filter((code) => code !== "")
    .sort();

  return codes.join("|");
}

async function refreshNotificationDot() {
  try {
    const response = await fetch("../phpFolder/notification.php", { cache: "no-store" });
    const data = await response.json();
    const currentSignature = response.ok && data ? buildAlertsSignature(data.alerts) : "";
    const seenSignature = localStorage.getItem(SEEN_ALERTS_KEY) || "";
    const hasAlerts = currentSignature !== "" && currentSignature !== seenSignature;
    notificationButton.classList.toggle("has-alert", hasAlerts);
  } catch (error) {
    notificationButton.classList.remove("has-alert");
  }
}

async function showNotifications() {
  location.href = "../htmlFolder/notification.html";
}

function formatKitchenPanelStatus(devices) {
  if (!Array.isArray(devices) || devices.length === 0) {
    return "Cooking safety and climate";
  }

  const byId = new Map(
    devices.map((device) => [Number(device.device_id), String(device.status || "").trim().toLowerCase()])
  );

  const windowStatus = byId.get(5) === "on" ? "Window open" : "Window closed";
  const gasStatus = byId.get(6) === "on" ? "Gas stove on" : "Gas stove off";
  return `${windowStatus} | ${gasStatus}`;
}

async function refreshKitchenPanelStatus() {
  if (!kitchenPanelStatusElement) {
    return;
  }

  try {
    const response = await fetch("../phpFolder/Kitchen.php?room_id=1", { cache: "no-store" });
    const data = await response.json();

    if (!response.ok || data.status !== "success") {
      throw new Error(data.message || "Unable to load kitchen status");
    }

    kitchenPanelStatusElement.textContent = formatKitchenPanelStatus(data.devices);
  } catch (error) {
    kitchenPanelStatusElement.textContent = "Cooking safety and climate";
  }
}

refreshNotificationDot();
setInterval(refreshNotificationDot, 5000);
refreshInternetStatus();
refreshKitchenPanelStatus();
setInterval(refreshKitchenPanelStatus, 3000);
window.addEventListener("online", refreshInternetStatus);
window.addEventListener("offline", refreshInternetStatus);
var visibale =true;
document.querySelector("#Dashboard").addEventListener("click",visualboard );

function visualboard() {
const board=document.getElementsByClassName("container")[0];
if(visibale){
board.style.display='none';
document.getElementsByClassName("company-info")[0].style.marginTop="100px";
visibale=false;
}
else{
  board.style.display='block';
 
  document.getElementsByClassName("company-info")[0].style.marginTop="100px";
  visibale=true;
}
}

const voiceButton = document.querySelector("#voice-btn");
const voiceSendButton = document.querySelector("#voice-send-btn");
const voiceTextArea = document.querySelector("#voice-text");
const voiceStatus = document.querySelector("#voice-status");
const voiceButtonLabel = voiceButton ? voiceButton.querySelector(".btn-label") : null;

const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

document.querySelector("#Prompt").addEventListener("click",visualprompt );

function visualprompt() {
  const promptSection = document.querySelector("#command-box");
  if(visibale){
promptSection.style.display='none';
document.getElementsByClassName("company-info")[0].style.marginTop="100px";
visibale=false;
}
else{
  promptSection.style.display='block';
 
  document.getElementsByClassName("company-info")[0].style.marginTop="100px";
  visibale=true;
}

}

document.getElementsByClassName("code")[0].style.visibility='hidden';

