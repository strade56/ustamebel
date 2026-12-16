// Tailwind preset: tailwind.config.js -> presets: [require('./design-tokens/tailwind.preset.js')]
module.exports = {
  theme: {
    extend: {
      colors: {
        accent: { DEFAULT: '#1F5D4C', hover: '#174A3C', 50: '#E3EFEA', soft: '#9ED3B9', ondark: '#CFE5DB' },
        oak: '#A0714A', walnut: '#6B4A30',
        sand: { DEFAULT: '#F7F3EC', 100: '#FBF8F3', 200: '#F3E9D9', 300: '#EFE8DC' },
        line: { DEFAULT: '#E6DCCB', strong: '#D9CDB9', soft: '#F0E8DA', track: '#E3D6C2' },
        ink: { DEFAULT: '#1F1B16', 2: '#3D362F', label: '#5E554B', muted: '#6E6357' },
        success: { DEFAULT: '#2E7D4F', bg: '#E4F2E9' },
        danger: { DEFAULT: '#B3261E', bg: '#FBE9E7', dark: '#8C1D17' },
        warning: { DEFAULT: '#7A5000', bg: '#FFF3D6' },
        info: { DEFAULT: '#245B8F', bg: '#E6EFF8' },
      },
      fontFamily: {
        display: ['Manrope', 'system-ui', 'sans-serif'],
        sans: ['"Golos Text"', 'system-ui', 'sans-serif'],
      },
      borderRadius: { card: '16px', btn: '12px', panel: '12px' },
      height: { btn: '48px', 'btn-sm': '36px' },
    },
  },
};
