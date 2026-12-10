
const registerForm = document.getElementById("registerForm");
const loginForm = document.getElementById("loginForm");
const logoutButton = document.getElementById("logoutButton");
const message = document.getElementById("message");
const userInfo = document.getElementById("userInfo");

// Register
registerForm.addEventListener("submit", async function (event) {
    event.preventDefault();

    const username = document.getElementById("registerUsername").value;
    const password = document.getElementById("registerPassword").value;

    const response = await apiFetch("/api/auth/register", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            username: username,
            password: password
        })
    });

    if (!response) return;

    const data = await response.json();

    if (response.ok) {
        message.textContent = "Account created successfully";
        registerForm.reset();
    } else {
        message.textContent = data.error;
    }
});

// Login
loginForm.addEventListener("submit", async function (event) {
    event.preventDefault();

    const username = document.getElementById("loginUsername").value;
    const password = document.getElementById("loginPassword").value;

    const response = await apiFetch("/api/auth/login", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            username: username,
            password: password
        })
    });

    if (!response) return;

    const data = await response.json();

    if (response.ok) {
        message.textContent = "Login successful";
        loginForm.reset();
        loadUser();
    } else {
        message.textContent = data.error;
    }
});

// Logout
logoutButton.addEventListener("click", async function () {

    const response = await apiFetch("/api/auth/logout", {
        method: "POST"
    });

    if (!response) return;

    if (response.ok) {
        message.textContent = "Logged out successfully";
        userInfo.textContent = "Not logged in";
    }
});

// Current user
async function loadUser() {

    const response = await apiFetch("/api/auth/me");

    if (!response) return;

    if (response.ok) {
        const user = await response.json();
        userInfo.textContent = "Welcome, " + user.username;
    } else {
        userInfo.textContent = "Not logged in";
    }
}

loadUser();
