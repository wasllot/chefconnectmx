'use client';

import { UploadCloud } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useState, type ReactNode } from 'react';
import { useDropzone, type FileRejection } from 'react-dropzone';
import { toast } from 'sonner';
import type { CmsMediaAsset } from '@/application/read-models/cms';
import { cn } from '@/components/ui/cn';
import { uploadMediaAction } from '@/web/cms/media-actions';
import { MAX_UPLOAD_BYTES, MAX_UPLOAD_FILES, MEDIA_ACCEPT } from '@/web/cms/media-constants';
import { useActionMessage } from '../use-action-message';
import { rememberAssets } from './media-store';

const ACCEPT = Object.fromEntries(MEDIA_ACCEPT.map((type) => [type, []]));

/**
 * Subida múltiple con arrastrar y soltar (react-dropzone). Sube de uno en uno (progreso y error por archivo: un archivo
 * malo no tumba a los demás) a la carpeta actual; los errores `upload_invalid` se explican con el nombre del archivo.
 */
export function UploadZone({
  folderId,
  accept = 'any',
  onUploaded,
  compact = false,
  children,
}: {
  folderId: string | null;
  accept?: 'image' | 'any';
  onUploaded: (assets: readonly CmsMediaAsset[]) => void;
  compact?: boolean;
  children?: ReactNode;
}) {
  const t = useTranslations('cms.media');
  const reasons = useTranslations('cms.reasons');
  const message = useActionMessage();
  const [progress, setProgress] = useState<{ done: number; total: number } | null>(null);

  const upload = async (files: readonly File[]) => {
    if (files.length === 0) return;
    const queue = files.slice(0, MAX_UPLOAD_FILES);
    if (files.length > MAX_UPLOAD_FILES) toast.warning(reasons('count'));
    const uploaded: CmsMediaAsset[] = [];
    setProgress({ done: 0, total: queue.length });
    for (const [index, file] of queue.entries()) {
      const form = new FormData();
      form.append('files', file);
      if (folderId && folderId !== 'root') form.append('folderId', folderId);
      const result = await uploadMediaAction(form);
      if (result.ok) uploaded.push(...result.value);
      else toast.error(message(result), { duration: 10_000 });
      setProgress({ done: index + 1, total: queue.length });
    }
    setProgress(null);
    if (uploaded.length > 0) {
      rememberAssets(uploaded);
      toast.success(t('uploaded', { count: uploaded.length }));
      onUploaded(uploaded);
    }
  };

  const onDrop = (accepted: File[], rejected: FileRejection[]) => {
    for (const rejection of rejected) {
      const name = rejection.file.name;
      const tooBig = rejection.errors.some((e) => e.code === 'file-too-large');
      toast.error(reasons(tooBig ? 'too_big' : 'type', { name }), { duration: 10_000 });
    }
    void upload(accepted);
  };

  const { getRootProps, getInputProps, isDragActive } = useDropzone({
    onDrop,
    accept:
      accept === 'image'
        ? Object.fromEntries(MEDIA_ACCEPT.filter((m) => m.startsWith('image/')).map((m) => [m, []]))
        : ACCEPT,
    maxSize: MAX_UPLOAD_BYTES,
    multiple: true,
    disabled: progress !== null,
  });

  return (
    <div
      {...getRootProps()}
      className={cn(
        'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border border-dashed text-center transition-colors focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none',
        compact ? 'px-4 py-3' : 'px-6 py-8',
        isDragActive
          ? 'border-brand-700 bg-brand-50'
          : 'border-line bg-white hover:border-brand-300',
      )}
    >
      <input {...getInputProps()} aria-label={t('upload')} />
      <UploadCloud aria-hidden="true" className="size-5 text-brand-700" />
      <p className="text-sm font-semibold text-ink">
        {progress ? t('uploading', progress) : isDragActive ? t('dropActive') : t('drop')}
      </p>
      {!compact && <p className="text-xs text-stone">{t('dropHint')}</p>}
      {children}
    </div>
  );
}
