/** @type {import('tailwindcss').Config} */
module.exports = {
    darkMode: 'false', // Deaktiviert den Dark Mode vollständig
    content: [
        "./assets/**/*.js",
        "./templates/**/*.html.twig",
    ],
    theme: {
        extend: {
            fontFamily: {
                'geist': ['Geist', 'sans-serif'],
            },
        },
    },
    plugins: [],
}
