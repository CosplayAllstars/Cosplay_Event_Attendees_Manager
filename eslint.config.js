// ESLint flat config (0.27.0, Stage 10 Q5) for the plugin's
// browser JavaScript. The bundled Leaflet library is a
// third-party file and is not linted.
import js from "@eslint/js";

export default [
  js.configs.recommended,
  {
    files: ["assets/js/**/*.js"],
    languageOptions: {
      ecmaVersion: 2021,
      sourceType: "script",
      globals: {
        window: "readonly",
        document: "readonly",
        fetch: "readonly",
        FormData: "readonly",
        ceamPublic: "readonly",
        L: "readonly"
      }
    }
  },
  {
    ignores: ["assets/leaflet/**", "node_modules/**"]
  }
];
