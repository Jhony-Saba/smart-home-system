const loginForm = document.getElementById("loginForm");
const passwordInput = document.getElementById("password");
const passwordMessage = document.getElementById("passwordMessage");
// Password validation
passwordInput.addEventListener("input", function () {
    if (passwordInput.value.length === 0) {
        passwordMessage.textContent = "";
        passwordInput.style.border = "";
    } else if (passwordInput.value.length < 8) {
        passwordMessage.textContent = "Password must be at least 8 characters";
        passwordMessage.style.color = "red";
        passwordInput.style.border = "2px solid red";
    } else {
        passwordMessage.textContent = "Password accepted";
        passwordMessage.style.color = "green";
        
        passwordInput.style.border = "2px solid green";
    }
});


//LOGIN
loginForm.addEventListener("submit", async function (event) {
    event.preventDefault();

    const username = document.getElementById("username").value.trim();// Get the username value
    const password = passwordInput.value.trim();// Get the password value

    if (password.length < 8) {
        passwordMessage.textContent = "Password must be at least 8 characters";
        passwordMessage.style.color = "red";
        passwordInput.style.border = "2px solid red";
        return;
    }
// Send the login data to the server
    const response = await fetch("../phpFolder/Login.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        credentials: "same-origin",
        body: JSON.stringify({
            username: username,
            password: password
        })
    });
// Handle the response
    const result = await response.json();// Parse the JSON response

    if (result.status === "success") {
        alert(result.message);
        window.location.href = "../phpFolder/Main.php";
    } else {
        alert(result.message);
       
    }
});
