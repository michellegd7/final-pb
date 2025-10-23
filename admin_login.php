<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            background: white;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            max-width: 450px;
            width: 100%;
        }

        h2 {
            text-align: center;
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 28px;
        }

        .subtitle {
            text-align: center;
            color: #7f8c8d;
            margin-bottom: 30px;
            font-size: 14px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #5a6c7d;
            font-weight: 600;
            font-size: 14px;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 20px;
            border: 2px solid #e9ecef;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            transition: border-color 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #667eea;
        }

        .submit-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .form-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
        }

        .form-link p {
            color: #7f8c8d;
            font-size: 14px;
        }

        .form-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s;
        }

        .form-link a:hover {
            color: #764ba2;
            text-decoration: underline;
        }

        /* ============================================
        EXISTING STYLES (Keep your original CSS above this)
        ============================================ */

        /* ============================================
        TABLET BREAKPOINT (768px - 1024px)
        ============================================ */
        @media (max-width: 1024px) and (min-width: 769px) {
            .container {
                max-width: 420px;
                padding: 35px;
            }
        }

        /* ============================================
        MOBILE BREAKPOINT (max-width: 768px)
        ============================================ */
        @media (max-width: 768px) {
            body {
                padding: 15px;
            }

            .container {
                padding: 30px 25px;
                max-width: 100%;
            }

            h2 {
                font-size: 24px;
                margin-bottom: 8px;
            }

            .subtitle {
                font-size: 13px;
                margin-bottom: 25px;
            }

            label {
                font-size: 13px;
            }

            input[type="text"],
            input[type="password"] {
                padding: 14px 12px;
                margin-bottom: 18px;
                font-size: 16px;
                /* Prevents zoom on iOS */
                min-height: 48px;
                -webkit-appearance: none;
                appearance: none;
            }

            input:focus {
                box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            }

            .submit-btn {
                padding: 16px;
                font-size: 16px;
                min-height: 52px;
            }

            .submit-btn:active {
                transform: translateY(0);
            }

            .form-link p {
                font-size: 13px;
                line-height: 1.6;
            }

            .form-link a {
                display: inline-block;
                padding: 4px 0;
                min-height: 44px;
                line-height: 36px;
            }
        }

        /* ============================================
        SMALL MOBILE BREAKPOINT (max-width: 480px)
        ============================================ */
        @media (max-width: 480px) {
            .container {
                padding: 25px 20px;
                border-radius: 10px;
            }

            h2 {
                font-size: 22px;
            }

            .subtitle {
                font-size: 12px;
                margin-bottom: 20px;
            }

            label {
                font-size: 13px;
                margin-bottom: 6px;
            }

            input[type="text"],
            input[type="password"] {
                padding: 13px 12px;
                margin-bottom: 16px;
            }

            .submit-btn {
                padding: 15px;
                font-size: 15px;
            }

            .form-link {
                margin-top: 18px;
                padding-top: 18px;
            }

            .form-link p {
                font-size: 12px;
            }
        }

        /* ============================================
        VERY SMALL SCREENS (max-width: 360px)
        ============================================ */
        @media (max-width: 360px) {
            .container {
                padding: 20px 15px;
            }

            h2 {
                font-size: 20px;
            }

            .subtitle {
                font-size: 11px;
            }
        }

        /* ============================================
        LANDSCAPE MODE ADJUSTMENTS
        ============================================ */
        @media (max-width: 768px) and (orientation: landscape) {
            body {
                padding-top: 20px;
                padding-bottom: 20px;
            }

            .container {
                max-width: 500px;
            }

            h2 {
                font-size: 22px;
                margin-bottom: 6px;
            }

            .subtitle {
                margin-bottom: 20px;
            }

            input[type="text"],
            input[type="password"] {
                margin-bottom: 15px;
                padding: 12px;
            }

            .submit-btn {
                padding: 14px;
            }

            .form-link {
                margin-top: 15px;
                padding-top: 15px;
            }
        }

        /* ============================================
        ACCESSIBILITY & TOUCH IMPROVEMENTS
        ============================================ */
        @media (hover: none) and (pointer: coarse) {

            /* Improve touch targets for mobile devices */
            .submit-btn {
                min-height: 48px;
            }

            input[type="text"],
            input[type="password"] {
                min-height: 48px;
            }

            .form-link a {
                min-height: 44px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }
        }

        /* ============================================
           HIGH CONTRAST MODE
        ============================================ */
        @media (prefers-contrast: high) {
            .container {
                border: 2px solid #2c3e50;
            }

            input[type="text"],
            input[type="password"] {
                border-width: 2px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <h2>Admin Login</h2>
        <p class="subtitle">Pink Blush Tailoring</p>

        <form onsubmit="handleSubmit(event)">
            <label>Username</label>
            <input type="text" id="username" placeholder="Enter username" required>

            <label>Password</label>
            <input type="password" id="password" placeholder="Enter password" required>

            <button type="submit" class="submit-btn">Login</button>

            <div class="form-link">
                <p>Don't have an account? <a href="admin_register.php">Register here</a></p>
            </div>
        </form>
    </div>

    <script>
        function handleSubmit(e) {
            e.preventDefault();

            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;

            const data = new FormData();
            data.append('action', 'login');
            data.append('role', 'admin');
            data.append('username', username);
            data.append('password', password);

            fetch('auth.php', {
                    method: 'POST',
                    body: data
                })
                .then(res => res.text())
                .then(response => {
                    if (response === 'success') {
                        window.location.href = 'admin_dashboard.php';
                    } else {
                        alert('Invalid Password. Please try again.');
                    }
                })
                .catch(error => {
                    alert('An error occurred. Please try again.');
                    console.error('Error:', error);
                });
        }
    </script>
</body>

</html>