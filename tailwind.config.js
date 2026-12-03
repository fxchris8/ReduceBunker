/** Tailwind CSS v3 config dengan token warna korporat SPIL (brand-*). Build: npm run build:css */
export default {
    content: [
        './resources/views/**/*.blade.php',
        './app/**/*.php',
        './public/js/**/*.js',
    ],
    theme: {
        extend: {
            colors: {
                brand: {
                    50: '#FFF1F2',
                    100: '#FFE0E3',
                    200: '#FEC6CC',
                    300: '#FBA0AA',
                    400: '#F46B7A',
                    500: '#E62E45',
                    600: '#CE0E2D',
                    700: '#B00B26',
                    800: '#920C23',
                    900: '#7A0E22',
                    950: '#450511',
                },
            },
        },
    },
};
