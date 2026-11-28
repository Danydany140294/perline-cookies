// Tailwind CSS, compilé dans public/css/tailwind.css (npm run front) au lieu d'être chargé depuis un CDN.
// Mêmes réglages que l'ancien « tailwind.config » écrit dans templates/base.html.twig.
module.exports = {
  content: ['./templates/**/*.twig', './public/js/**/*.js', './src/**/*.php'],
  theme: {
    extend: {
      colors: {
        chocolat: '#9A6B58',
        or: '#CCA748',
        creme: '#FAF7F2',
      },
    },
  },
  plugins: [],
};
