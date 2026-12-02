/** @type {import('tailwindcss').Config} */
export default {
  darkMode: ["class"],
  content: { files: [
    "./resources/**/*.{blade.php,js}",
    "./storage/framework/views/*.php",
    "./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php",
    "./app/**/*.{js,ts,jsx,tsx,mdx}",
    "./components/**/*.{js,ts,jsx,tsx,mdx}",
    "./lib/**/*.{js,ts,jsx,tsx,mdx}",
  ], transform: { tsx: (content) => content.split(/\s+/).filter(token => !token.includes("--spacing(")).join(" ") } },
  theme: {
    extend: {
      fontFamily: {
        sans: ["Be Vietnam Pro", "Arial", "sans-serif"],
      },
      fontSize: {
        xs: ["0.875rem", { lineHeight: "1.5" }],
        sm: ["0.9375rem", { lineHeight: "1.6" }],
      },
      colors: {
        slate: { 50: "#ffffff", 100: "#eef6fa", 200: "#cddfea", 300: "#8aafc4", 400: "#41657b", 500: "#37596d", 600: "#27475c", 700: "#203e52", 800: "#142f42", 900: "#10293a", 950: "#0b1e2b" },
        stone: { 50: "#ffffff", 100: "#eef6fa", 200: "#cddfea", 300: "#8aafc4", 400: "#41657b", 500: "#37596d", 600: "#27475c", 700: "#203e52", 800: "#142f42", 900: "#10293a", 950: "#0b1e2b" },
        gray: { 50: "#ffffff", 100: "#eef6fa", 200: "#cddfea", 300: "#8aafc4", 400: "#41657b", 500: "#37596d", 600: "#27475c", 700: "#203e52", 800: "#142f42", 900: "#10293a", 950: "#0b1e2b" },
        neutral: { 50: "#ffffff", 100: "#eef6fa", 200: "#cddfea", 300: "#8aafc4", 400: "#41657b", 500: "#37596d", 600: "#27475c", 700: "#203e52", 800: "#142f42", 900: "#10293a", 950: "#0b1e2b" },
        zinc: { 50: "#ffffff", 100: "#eef6fa", 200: "#cddfea", 300: "#8aafc4", 400: "#41657b", 500: "#37596d", 600: "#27475c", 700: "#203e52", 800: "#142f42", 900: "#10293a", 950: "#0b1e2b" },
        emerald: { 50: "#f4f9fc", 100: "#e5f2f9", 200: "#ffc4a0", 300: "#ff9c6a", 400: "#f8793d", 500: "#ef5b24", 600: "#c43c0b", 700: "#a52f08", 800: "#842606", 900: "#632007", 950: "#351005" },
        border: "hsl(var(--border))",
        input: "hsl(var(--input))",
        ring: "hsl(var(--ring))",
        background: "hsl(var(--background))",
        foreground: "hsl(var(--foreground))",
        primary: {
          DEFAULT: "hsl(var(--primary))",
          foreground: "hsl(var(--primary-foreground))",
        },
        secondary: {
          DEFAULT: "hsl(var(--secondary))",
          foreground: "hsl(var(--secondary-foreground))",
        },
        destructive: {
          DEFAULT: "hsl(var(--destructive))",
          foreground: "hsl(var(--destructive-foreground))",
        },
        muted: {
          DEFAULT: "hsl(var(--muted))",
          foreground: "hsl(var(--muted-foreground))",
        },
        accent: {
          DEFAULT: "hsl(var(--accent))",
          foreground: "hsl(var(--accent-foreground))",
        },
        popover: {
          DEFAULT: "hsl(var(--popover))",
          foreground: "hsl(var(--popover-foreground))",
        },
        card: {
          DEFAULT: "hsl(var(--card))",
          foreground: "hsl(var(--card-foreground))",
        },
      },
      borderRadius: {
        lg: "var(--radius)",
        md: "calc(var(--radius) - 2px)",
        sm: "calc(var(--radius) - 4px)",
      },
    },
  },
  plugins: [],
};
