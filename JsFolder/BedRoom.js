document.querySelector(".back").addEventListener("click", function () {
    window.location.href = "../htmlFolder/main.html";
});

const controlButtons = document.querySelectorAll(".control");

syncStatusClasses();
loadDevices();

controlButtons.forEach(function (button) {
    button.addEventListener("click", function () {
        toggleDevice(button);
    });
});

function applyStatusStyle(statusElement, statusValue) {
    const normalizedStatus = String(statusValue).trim().toLowerCase();
    const button = statusElement.closest(".control");
    const displayStatus = getDisplayStatus(button, normalizedStatus);
    const activeStatus = isActiveStatus(normalizedStatus) ? "on" : "off";

    statusElement.textContent = displayStatus;
    statusElement.classList.remove("status--on", "status--off");
    statusElement.classList.add(activeStatus === "on" ? "status--on" : "status--off");
}

function syncStatusClasses() {
    document.querySelectorAll(".status").forEach(function (statusElement) {
        applyStatusStyle(statusElement, statusElement.textContent);
    });
}

function usesOpenCloseStatus(button) {
    return button && (button.id === "bedroom-window" || button.id === "bedroom-curtains");
}

function isActiveStatus(statusValue) {
    return statusValue === "on" || statusValue === "open";
}

function getDisplayStatus(button, statusValue) {
    if (usesOpenCloseStatus(button)) {
        return isActiveStatus(statusValue) ? "open" : "close";
    }

    return isActiveStatus(statusValue) ? "on" : "off";
}

function getNextStatus(button, currentStatus) {
    if (usesOpenCloseStatus(button)) {
        return currentStatus === "open" ? "close" : "open";
    }

    return currentStatus === "on" ? "off" : "on";
}

function getBackendStatus(button, statusValue) {
    if (usesOpenCloseStatus(button)) {
        return statusValue === "open" ? "on" : "off";
    }

    return statusValue;
}

async function loadDevices() {
    const firstButton = controlButtons[0];

    if (!firstButton) {
        return;
    }

    const roomId = Number(firstButton.dataset.roomId);

    try {
        const response = await fetch(`../phpFolder/Bedroom.php?room_id=${roomId}`);
        const result = await response.json();

        if (result.status !== "success") {
            console.error(result.message || "Failed to load bedroom devices");
            return;
        }

        result.devices.forEach(function (device) {
            const button = document.querySelector(`[data-device-id="${device.device_id}"]`);

            if (!button) {
                return;
            }

            const statusElement = button.querySelector(".status");
            applyStatusStyle(statusElement, device.status);
        });
    } catch (error) {
        console.error("Failed to load bedroom devices", error);
    }
}

async function toggleDevice(button) {
    const statusElement = button.querySelector(".status");
    const currentStatus = statusElement.textContent.trim().toLowerCase();
    const nextStatus = getNextStatus(button, currentStatus);

    const payload = {
        device_id: Number(button.dataset.deviceId),
        room_id: Number(button.dataset.roomId),
        status: getBackendStatus(button, nextStatus)
    };

    try {
        const response = await fetch("../phpFolder/Bedroom.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });

        const result = await response.json();

        if (result.status === "success") {
            applyStatusStyle(statusElement, result.new_status);
            return;
        }

        alert(result.message || "Failed to update bedroom device status");
    } catch (error) {
        alert("Connection error");
    }
}
