<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Admin | InvEngine</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body style="display: flex; justify-content: center; align-items: center; background: #e0e7ff; height: 100vh;">

    <div id="toast-container"></div>

    <div class="login-box">
        <h2>Create Admin</h2>
        <p style="margin-bottom: 20px; font-size: 0.9rem; color: #6b7280;">Register a new dashboard user.</p>
        <form id="signup-form">
            <input type="text" id="reg-user" placeholder="Choose a Username" required>
            <input type="password" id="reg-pass" placeholder="Create a Password" required>
            <button type="submit">Create Account</button>
        </form>
        <div style="margin-top: 15px;">
            <a href="index.html" style="font-size: 0.85rem; color: var(--primary); text-decoration: none;">&larr; Back to Login</a>
        </div>
    </div>

    <script>
        function showToast(msg, isError = false) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `toast ${isError ? 'error' : ''}`;
            toast.style.cssText = `background: ${isError ? '#ef4444' : '#10b981'}; color: white; padding: 12px 20px; border-radius: 8px; margin-top: 10px;`;
            toast.innerText = msg;
            container.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }

        document.getElementById('signup-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const user = document.getElementById('reg-user').value;
            const pass = document.getElementById('reg-pass').value;

            try {
                const res = await fetch('api/web_signup.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ username: user, password: pass })
                });

                const data = await res.json();

                if (res.ok) {
                    showToast(data.message);
                    document.getElementById('signup-form').reset();
                    // Redirect to login after 2 seconds
                    setTimeout(() => window.location.href = 'index.html', 2000);
                } else {
                    showToast(data.error, true);
                }
            } catch (err) {
                showToast("Network error. Please try again.", true);
            }
        });
    </script>
</body>
</html>