/** Archivo subido desde un formulario, tal como se reenvía a la API (que valida tamaño, tipo y firma real). */
export interface UploadedFile {
  readonly fileName: string;
  readonly contentType: string;
  readonly data: Uint8Array;
}
