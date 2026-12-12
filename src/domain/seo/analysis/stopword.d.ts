// Tipos mínimos de las listas de `stopword` (MIT) que usa el análisis. Se importan los archivos por idioma, no el
// paquete completo, para no llevar al navegador las listas de 60 idiomas.
declare module 'stopword/src/stopwords_spa.js' {
  export const spa: readonly string[];
}

declare module 'stopword/src/stopwords_eng.js' {
  export const eng: readonly string[];
}
