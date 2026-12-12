import { startTransition, type FormEvent } from 'react';

/**
 * `onSubmit` para formularios con `useActionState`. React 19 vacía los campos no controlados al terminar la acción que se
 * pasa en `action`, así que tras un error (fecha sin disponibilidad, contraseña equivocada…) la persona tendría que llenar
 * todo otra vez. Con JavaScript, el formulario se envía desde aquí dentro de una transición: React no ejecuta la `action`
 * del formulario (el evento ya está cancelado), conserva el estado pendiente de `useFormStatus` y no restablece nada. Sin
 * JavaScript (antes de hidratar), el formulario se sigue enviando por su `action`.
 */
export function keepFieldsOnSubmit(dispatch: (payload: FormData) => void) {
  return (event: FormEvent<HTMLFormElement>): void => {
    event.preventDefault();
    const submitter = (event.nativeEvent as SubmitEvent).submitter;
    const formData = new FormData(event.currentTarget, submitter);
    startTransition(() => dispatch(formData));
  };
}
