'use client';

import Placeholder from '@tiptap/extension-placeholder';
import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
  Bold,
  Heading2,
  Heading3,
  Italic,
  Link2,
  Link2Off,
  List,
  ListOrdered,
  Quote,
  Redo2,
  Undo2,
} from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from '@/components/ui/cn';
import { isSafeHref, localeOfPath } from '@/web/cms/paths';
import { LinkDialog, type LinkDialogInitial, type LinkDialogResult } from './link-dialog';

/**
 * Editor de texto enriquecido (Tiptap) para los campos `richText` del catálogo: párrafos, subtítulos (h2–h3), negritas,
 * cursivas, listas, citas y enlaces. Solo produce etiquetas de la lista permitida (API-CMS §1.2); la API sanea al guardar y
 * el sitio vuelve a sanear al pintar. Los enlaces se escriben en un diálogo (`LinkDialog`) que los valida (https, mailto,
 * tel o rutas del sitio) y permite abrirlos en otra pestaña.
 */
export function RichTextEditor({
  value,
  onChange,
  readOnly = false,
  id,
  labelledBy,
}: {
  value: string;
  onChange: (html: string) => void;
  readOnly?: boolean;
  id?: string;
  labelledBy?: string;
}) {
  const t = useTranslations('cms.richText');
  const last = useRef(value);

  const editor = useEditor({
    immediatelyRender: false,
    editable: !readOnly,
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3] },
        code: false,
        codeBlock: false,
        horizontalRule: false,
        underline: false,
        strike: false,
        link: {
          openOnClick: false,
          autolink: false,
          protocols: ['mailto', 'tel'],
          isAllowedUri: (url) => isSafeHref(url),
          HTMLAttributes: { rel: null, target: null },
        },
      }),
      Placeholder.configure({ placeholder: t('placeholder') }),
    ],
    content: value || '',
    editorProps: {
      attributes: {
        class:
          'cms-rich-text min-h-32 rounded-b-lg border border-t-0 border-line bg-white px-3 py-2 text-sm leading-relaxed text-ink outline-none focus-visible:border-brand-700',
        ...(id ? { id } : {}),
        ...(labelledBy ? { 'aria-labelledby': labelledBy } : {}),
        'aria-multiline': 'true',
        role: 'textbox',
      },
    },
    onUpdate: ({ editor: current }) => {
      const html = current.isEmpty ? '' : current.getHTML();
      last.current = html;
      onChange(html);
    },
  });

  // Un cambio que viene de fuera (deshacer de Puck, restaurar una versión) reemplaza el contenido.
  useEffect(() => {
    if (!editor || value === last.current) return;
    last.current = value;
    editor.commands.setContent(value || '', { emitUpdate: false });
  }, [editor, value]);

  return (
    <div>
      <Toolbar editor={editor} label={t('toolbar')} disabled={readOnly} />
      <EditorContent editor={editor} />
    </div>
  );
}

function Toolbar({
  editor,
  label,
  disabled,
}: {
  editor: Editor | null;
  label: string;
  disabled: boolean;
}) {
  const t = useTranslations('cms.richText');
  const state = useEditorState({
    editor,
    selector: ({ editor: e }) =>
      e
        ? {
            bold: e.isActive('bold'),
            italic: e.isActive('italic'),
            h2: e.isActive('heading', { level: 2 }),
            h3: e.isActive('heading', { level: 3 }),
            bullet: e.isActive('bulletList'),
            ordered: e.isActive('orderedList'),
            quote: e.isActive('blockquote'),
            link: e.isActive('link'),
            canUndo: e.can().undo(),
            canRedo: e.can().redo(),
          }
        : null,
  });

  const run = (action: (chain: ReturnType<Editor['chain']>) => ReturnType<Editor['chain']>) => {
    if (!editor) return;
    action(editor.chain().focus()).run();
  };

  // Diálogo de enlace: lo que había al abrirlo (destino, pestaña y si hay texto seleccionado).
  const [link, setLinkState] = useState<LinkDialogInitial | null>(null);

  const openLink = () => {
    if (!editor) return;
    const attrs = editor.getAttributes('link');
    const href = (attrs['href'] as string | undefined) ?? '';
    setLinkState({
      href,
      newTab: href ? attrs['target'] === '_blank' : null,
      needsText: editor.state.selection.empty && !editor.isActive('link'),
    });
  };

  const applyLink = ({ href, newTab, text }: LinkDialogResult) => {
    if (!editor || !link || !isSafeHref(href)) return;
    // Las rutas del sitio se guardan sin idioma: el sitio agrega el del idioma visitado.
    const prefixed = localeOfPath(href);
    const clean = prefixed ? href.slice(prefixed.length + 1) || '/' : href;
    const attrs = {
      href: clean,
      target: newTab ? '_blank' : null,
      rel: newTab ? 'noopener noreferrer' : null,
    };
    const chain = editor.chain().focus();
    if (link.needsText) {
      // Sin selección: se inserta el texto (o el destino) ya enlazado.
      chain
        .insertContent({ type: 'text', text: text || clean, marks: [{ type: 'link', attrs }] })
        .run();
    } else {
      chain.extendMarkRange('link').setLink(attrs).run();
    }
    setLinkState(null);
  };

  const removeLink = () => {
    editor?.chain().focus().extendMarkRange('link').unsetLink().run();
    setLinkState(null);
  };

  const buttons: Array<{
    key: string;
    icon: ReactNode;
    active?: boolean;
    onClick: () => void;
    off?: boolean;
  }> = [
    { key: 'bold', icon: <Bold />, active: state?.bold, onClick: () => run((c) => c.toggleBold()) },
    {
      key: 'italic',
      icon: <Italic />,
      active: state?.italic,
      onClick: () => run((c) => c.toggleItalic()),
    },
    {
      key: 'h2',
      icon: <Heading2 />,
      active: state?.h2,
      onClick: () => run((c) => c.toggleHeading({ level: 2 })),
    },
    {
      key: 'h3',
      icon: <Heading3 />,
      active: state?.h3,
      onClick: () => run((c) => c.toggleHeading({ level: 3 })),
    },
    {
      key: 'bulletList',
      icon: <List />,
      active: state?.bullet,
      onClick: () => run((c) => c.toggleBulletList()),
    },
    {
      key: 'orderedList',
      icon: <ListOrdered />,
      active: state?.ordered,
      onClick: () => run((c) => c.toggleOrderedList()),
    },
    {
      key: 'quote',
      icon: <Quote />,
      active: state?.quote,
      onClick: () => run((c) => c.toggleBlockquote()),
    },
    { key: 'link', icon: <Link2 />, active: state?.link, onClick: openLink },
    {
      key: 'unlink',
      icon: <Link2Off />,
      off: !state?.link,
      onClick: () => run((c) => c.extendMarkRange('link').unsetLink()),
    },
    { key: 'undo', icon: <Undo2 />, off: !state?.canUndo, onClick: () => run((c) => c.undo()) },
    { key: 'redo', icon: <Redo2 />, off: !state?.canRedo, onClick: () => run((c) => c.redo()) },
  ];

  return (
    <div
      role="toolbar"
      aria-label={label}
      className="flex flex-wrap gap-0.5 rounded-t-lg border border-line bg-cream/60 p-1"
    >
      {buttons.map((button) => (
        <button
          key={button.key}
          type="button"
          title={t(button.key as 'bold')}
          aria-label={t(button.key as 'bold')}
          aria-pressed={button.active === undefined ? undefined : button.active}
          disabled={disabled || !editor || button.off}
          onMouseDown={(event) => event.preventDefault()}
          onClick={button.onClick}
          className={cn(
            'inline-flex size-8 items-center justify-center rounded-md text-stone transition-colors hover:bg-night/5 hover:text-ink disabled:opacity-35 [&_svg]:size-4',
            button.active && 'bg-night text-cream hover:bg-night hover:text-cream',
          )}
        >
          {button.icon}
        </button>
      ))}
      <LinkDialog
        open={link !== null}
        initial={link ?? { href: '', newTab: null, needsText: false }}
        onOpenChange={(open) => {
          if (!open) setLinkState(null);
        }}
        onSubmit={applyLink}
        onRemove={removeLink}
        onCloseAutoFocus={() => editor?.commands.focus()}
      />
    </div>
  );
}
