document.querySelector(".back").addEventListener("click", function () {
    window.location.href = "../htmlFolder/main.html";
});

const controlButtons = document.querySelectorAll(".control");

syncStatusClasses();

controlButtons.forEach(function (button) {
    getDeviceStatus(button);
    button.addEventListener("click", function () {
        toggleDevice(button);
    });
});

function applyStatusStyle(statusElement, statusValue) {
    const normalizedStatus = String(statusValue).trim().toLowerCase();
    statusElement.textContent = normalizedStatus;
    statusElement.classList.remove("status--on", "status--off");
    statusElement.classList.add(normalizedStatus === "on" ? "status--on" : "status--off");
}

function syncStatusClasses() {
    document.querySelectorAll(".status").forEach(function (statusElement) {
        applyStatusStyle(statusElement, statusElement.textContent);
    });
}

async function getDeviceStatus(button) {
    const statusElement = button.querySelector(".status");
    const deviceId = Number(button.dataset.deviceId);
    const roomId = Number(button.dataset.roomId);

    try {
        const response = await fetch(`../phpFolder/Livingroom.php?device_id=${deviceId}&room_id=${roomId}`);
        const result = await response.json();

        if (result.status === "success") {
            applyStatusStyle(statusElement, result.device_status);
        }
    } catch (error) {
        console.error("Failed to load device status", error);
    }
}
// Toggle device status
async function toggleDevice(button) {
    const statusElement = button.querySelector(".status");
    const currentStatus = statusElement.textContent.trim().toLowerCase();
    const nextStatus = currentStatus === "on" ? "off" : "on";
// console.log(currentStatus);
    const payload = {
        device_id: Number(button.dataset.deviceId),
        room_id: Number(button.dataset.roomId),
        status: nextStatus
    };

    try {
        const response = await fetch("../phpFolder/Livingroom.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(payload)
        });

        const result = await response.json();

        if (result.status === "success" && result.command_done === true) {
            applyStatusStyle(statusElement, result.requested_status || result.new_status);
        } else {
            alert(result.message || "Failed to update device status");
        }
    } catch (error) {
        alert("Connection error");
    }
}
