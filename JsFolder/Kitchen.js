document.querySelector(".back").addEventListener("click", function () {
    window.location.href = "../htmlFolder/main.html";
});

const controlButtons = document.querySelectorAll(".control");

syncStatusClasses();
loadDevices();
setInterval(loadDevices, 3000);

controlButtons.forEach(function (button) {
    button.addEventListener("click", function () {
        toggleDevice(button);
    });
});

function getDisplayStatus(button, normalizedStatus) {
    const deviceId = Number(button.dataset.deviceId);

    if (deviceId === 5) {
        return normalizedStatus === "on" ? "open" : "close";
    }

    return normalizedStatus;
}

function applyStatusStyle(button, statusElement, statusValue) {
    const normalizedStatus = String(statusValue).trim().toLowerCase();
    button.dataset.status = normalizedStatus;
    statusElement.textContent = getDisplayStatus(button, normalizedStatus);
    statusElement.classList.remove("status--on", "status--off");
    statusElement.classList.add(normalizedStatus === "on" ? "status--on" : "status--off");
}

function syncStatusClasses() {
    document.querySelectorAll(".control").forEach(function (button) {
        const statusElement = button.querySelector(".status");

        if (!statusElement) {
            return;
        }

        const initialStatus = Number(button.dataset.deviceId) === 5 ? "off" : statusElement.textContent;
        applyStatusStyle(button, statusElement, initialStatus);
    });
}

async function loadDevices() {
    const firstButton = controlButtons[0];

    if (!firstButton) {
        return;
    }

    const roomId = Number(firstButton.dataset.roomId);

    try {
        const response = await fetch(`../phpFolder/Kitchen.php?room_id=${roomId}`);
        const result = await response.json();

        if (result.status === "success") {
            result.devices.forEach(function (device) {
                const button = document.querySelector(`[data-device-id="${device.device_id}"]`);

                if (button) {
                    const statusElement = button.querySelector(".status");
                    applyStatusStyle(button, statusElement, device.status);
                }
            });
        }
    } catch (error) {
        console.error("Failed to load devices", error);
    }
}

async function toggleDevice(button) {
    const statusElement = button.querySelector(".status");
    const currentStatus = String(button.dataset.status || "off").trim().toLowerCase();
    const nextStatus = currentStatus === "on" ? "off" : "on";

    const payload = {
        device_id: Number(button.dataset.deviceId),
        room_id: Number(button.dataset.roomId),
        status: nextStatus
    };

    try {
        const response = await fetch("../phpFolder/Kitchen.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });

        const result = await response.json();

        if (result.status === "success") {
            applyStatusStyle(button, statusElement, result.new_status);
        } else {
            alert(result.message || "Failed to update device status");
        }
    } catch (error) {
        alert("Connection error");
    }
}
