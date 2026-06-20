let doorstatus = "closed";

const keypad = document.querySelector(".keypad");
const openButton = document.querySelector(".open-btn");
const statusElement = document.querySelector(".Status");
const codeInput = document.getElementById("door-code");

keypad.addEventListener("click", handleKeypadClick);
openButton.addEventListener("click", openDoor);

loadDoorStatus();

function handleKeypadClick(event) {
    const btn = event.target.closest("button");
    if (!btn) {
        return;
    }

    const action = btn.dataset.action;
    const key = btn.dataset.key;

    if (action === "delete") {
        codeInput.value = codeInput.value.slice(0, -1);
    } else if (key) {
        codeInput.value += key;
    }

    codeInput.focus();
}

function applyDoorUi(statusValue) {
    const normalizedStatus = String(statusValue).trim().toLowerCase();
    const isOpen = normalizedStatus === "on" || normalizedStatus === "open" || normalizedStatus === "opened";

    doorstatus = isOpen ? "open" : "closed";
    openButton.textContent = isOpen ? "Close" : "Open";
    openButton.style.backgroundColor = isOpen ? "red" : "blue";

    statusElement.textContent = isOpen ? "Opened" : "Closed";
    statusElement.classList.remove("Status-opened", "Status-closed");
    statusElement.classList.add(isOpen ? "Status-opened" : "Status-closed");
}

async function loadDoorStatus() {
    try {
        const response = await fetch("../phpFolder/MainDoor.php", {
            method: "GET",
            credentials: "same-origin"
        });
        const result = await response.json();

        if (result.status === "success") {
            applyDoorUi(result.device_status);
        }
    } catch (error) {
        console.error("Failed to load door status", error);
    }
}

async function openDoor() {
    const enteredCode = codeInput.value.trim();

    if (enteredCode === "") {
        alert("Please enter door code.");
        return;
    }

    const nextStatus = doorstatus === "closed" ? "on" : "off";
    const payload = {
        device_id: Number(openButton.dataset.deviceId || 13),
        room_id: Number(openButton.dataset.roomId || 4),
        status: nextStatus,
        pass: enteredCode
    };

    try {
        const response = await fetch("../phpFolder/MainDoor.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            credentials: "same-origin",
            body: JSON.stringify(payload)
        });
        const result = await response.json();

        if (result.status === "success") {
            applyDoorUi(result.new_status);
            alert(doorstatus === "open" ? "Door opened!" : "Door closed!");
            codeInput.value = "";
        } else {
            alert(result.message || "Failed to update door status");
        }
    } catch (error) {
        alert("Connection error");
    }
}
