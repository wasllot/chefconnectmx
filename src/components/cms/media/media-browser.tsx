'use client';

import {
  FileText,
  Folder,
  FolderOpen,
  FolderPlus,
  ImageOff,
  LayoutGrid,
  List,
  Pencil,
  Search,
  Trash2,
} from 'lucide-react';
import { useLocale, useTranslations } from 'next-intl';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import type { CmsMediaAsset, CmsMediaFolder } from '@/application/read-models/cms';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { FieldError, Input, Label, NativeSelect } from '@/components/ui/field';
import {
  createFolderAction,
  deleteFolderAction,
  listFoldersAction,
  listMediaAction,
  renameFolderAction,
} from '@/web/cms/media-actions';
import { useActionMessage } from '../use-action-message';
import { MediaDetails } from './media-details';
import { formatBytes, rememberAssets, rememberBase, thumbUrl } from './media-store';
import { UploadZone } from './upload-zone';

const PER_PAGE = 40;
type Sort = 'newest' | 'oldest' | 'name' | 'size';
const SORTS: Record<Sort, { sort: 'createdAt' | 'name' | 'size'; dir: 'asc' | 'desc' }> = {
  newest: { sort: 'createdAt', dir: 'desc' },
  oldest: { sort: 'createdAt', dir: 'asc' },
  name: { sort: 'name', dir: 'asc' },
  size: { sort: 'size', dir: 'desc' },
};

/**
 * Biblioteca de medios: carpetas, búsqueda, filtro por tipo, orden, cuadrícula o lista, subida con arrastrar y soltar y,
 * en la pantalla de Medios, el panel de detalles (textos por idioma, punto focal, usos y borrado). La reutiliza el selector
 * de imágenes del builder (`mode="picker"`): ahí un clic elige.
 */
export function MediaBrowser({
  mode,
  accept = 'any',
  selectedId = null,
  onSelect,
}: {
  mode: 'library' | 'picker';
  accept?: 'image' | 'any';
  selectedId?: string | null;
  onSelect?: (asset: CmsMediaAsset) => void;
}) {
  const t = useTranslations('cms.media');
  const locale = useLocale();
  const message = useActionMessage();
  const [folders, setFolders] = useState<readonly CmsMediaFolder[]>([]);
  const [folderId, setFolderId] = useState<string>('');
  const [query, setQuery] = useState('');
  const [debounced, setDebounced] = useState('');
  const [type, setType] = useState<'' | 'image' | 'pdf'>(accept === 'image' ? 'image' : '');
  const [sort, setSort] = useState<Sort>('newest');
  const [view, setView] = useState<'grid' | 'list'>('grid');
  const [items, setItems] = useState<readonly CmsMediaAsset[]>([]);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [base, setBase] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(null);
  // Cada subida o cambio de carpetas vuelve a pedir la lista (y las carpetas, con sus conteos).
  const [refresh, setRefresh] = useState(0);
  const [loadedKey, setLoadedKey] = useState<string | null>(null);
  const [loadingMore, setLoadingMore] = useState(false);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(query.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [query]);

  const filters = useMemo(
    () => ({
      ...(debounced ? { q: debounced } : {}),
      ...(folderId ? { folderId } : {}),
      ...(type ? { type } : {}),
      ...SORTS[sort],
      perPage: PER_PAGE,
    }),
    [debounced, folderId, type, sort],
  );
  const queryKey = JSON.stringify([filters, refresh]);
  const loading = loadedKey !== queryKey;

  const apply = useCallback(
    (
      list: { items: readonly CmsMediaAsset[]; total: number; mediaBaseUrl: string | null },
      nextPage: number,
      append: boolean,
    ) => {
      rememberAssets(list.items);
      rememberBase(list.mediaBaseUrl);
      setBase(list.mediaBaseUrl);
      setItems((current) => (append ? [...current, ...list.items] : list.items));
      setTotal(list.total);
      setPage(nextPage);
    },
    [],
  );

  useEffect(() => {
    let alive = true;
    void listMediaAction({ ...filters, page: 1 }).then((result) => {
      if (!alive) return;
      setLoadedKey(queryKey);
      if (result.ok) apply(result.value, 1, false);
      else toast.error(message(result));
    });
    return () => {
      alive = false;
    };
  }, [filters, queryKey, apply, message]);

  useEffect(() => {
    let alive = true;
    void listFoldersAction().then((result) => {
      if (alive && result.ok) setFolders(result.value);
    });
    return () => {
      alive = false;
    };
  }, [refresh]);

  const reload = () => setRefresh((value) => value + 1);

  const loadMore = async () => {
    setLoadingMore(true);
    const result = await listMediaAction({ ...filters, page: page + 1 });
    setLoadingMore(false);
    if (result.ok) apply(result.value, page + 1, true);
    else toast.error(message(result));
  };

  const opened = useMemo(() => items.find((item) => item.id === openId) ?? null, [items, openId]);

  const onUploaded = (assets: readonly CmsMediaAsset[]) => {
    reload();
    if (mode === 'picker' && assets[0] && (accept !== 'image' || assets[0].kind === 'image')) {
      onSelect?.(assets[0]);
    }
  };

  const choose = (asset: CmsMediaAsset) => {
    if (mode === 'picker') {
      if (accept === 'image' && asset.kind !== 'image') return;
      onSelect?.(asset);
    } else {
      setOpenId(asset.id);
    }
  };

  return (
    <div className="grid gap-5">
      <div className="grid min-w-0 gap-5 md:grid-cols-[220px_1fr]">
        <FolderList
          folders={folders}
          current={folderId}
          onChange={setFolderId}
          onChanged={reload}
          editable={mode === 'library'}
        />

        <div className="min-w-0 space-y-4">
          <UploadZone
            folderId={folderId && folderId !== 'root' ? folderId : null}
            accept={accept}
            onUploaded={onUploaded}
            compact={mode === 'picker'}
          />

          <div className="flex flex-wrap items-center gap-2">
            <div className="relative w-full sm:w-64">
              <Search
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-stone"
              />
              <Input
                type="search"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder={t('search')}
                aria-label={t('search')}
                className="pl-9"
              />
            </div>
            {accept !== 'image' && (
              <NativeSelect
                aria-label={t('type.all')}
                value={type}
                onChange={(event) => setType(event.target.value as '' | 'image' | 'pdf')}
                className="w-auto"
              >
                <option value="">{t('type.all')}</option>
                <option value="image">{t('type.image')}</option>
                <option value="pdf">{t('type.pdf')}</option>
              </NativeSelect>
            )}
            <NativeSelect
              aria-label={t('sort.label')}
              value={sort}
              onChange={(event) => setSort(event.target.value as Sort)}
              className="w-auto"
            >
              {(Object.keys(SORTS) as Sort[]).map((key) => (
                <option key={key} value={key}>
                  {t(`sort.${key}`)}
                </option>
              ))}
            </NativeSelect>
            <div className="ml-auto flex gap-1" role="group" aria-label={t('view.grid')}>
              <Button
                type="button"
                size="icon-sm"
                variant={view === 'grid' ? 'dark' : 'ghost'}
                aria-pressed={view === 'grid'}
                aria-label={t('view.grid')}
                title={t('view.grid')}
                onClick={() => setView('grid')}
              >
                <LayoutGrid />
              </Button>
              <Button
                type="button"
                size="icon-sm"
                variant={view === 'list' ? 'dark' : 'ghost'}
                aria-pressed={view === 'list'}
                aria-label={t('view.list')}
                title={t('view.list')}
                onClick={() => setView('list')}
              >
                <List />
              </Button>
            </div>
          </div>

          {!loading && items.length === 0 ? (
            <div className="rounded-2xl border border-dashed border-line bg-white/60 px-6 py-12 text-center">
              <p className="font-semibold text-ink">{t('empty.title')}</p>
              <p className="mt-1 text-sm text-stone">{t('empty.description')}</p>
            </div>
          ) : view === 'grid' ? (
            <ul
              className={cn(
                'grid gap-3',
                mode === 'picker'
                  ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4'
                  : 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5',
              )}
            >
              {items.map((asset) => (
                <li key={asset.id}>
                  <button
                    type="button"
                    onClick={() => choose(asset)}
                    aria-pressed={mode === 'picker' ? selectedId === asset.id : undefined}
                    disabled={mode === 'picker' && accept === 'image' && asset.kind !== 'image'}
                    className={cn(
                      'group block w-full overflow-hidden rounded-xl border bg-white text-left transition-shadow focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none disabled:opacity-40',
                      selectedId === asset.id || openId === asset.id
                        ? 'border-brand-700 ring-2 ring-brand-700/30'
                        : 'border-line hover:shadow-md',
                    )}
                  >
                    <Thumb asset={asset} base={base} />
                    <span className="block truncate px-2.5 pt-2 text-xs font-medium text-ink">
                      {asset.originalName}
                    </span>
                    <span className="flex items-center justify-between gap-2 px-2.5 pb-2 text-[0.6875rem] text-stone">
                      <span>{t('usageCount', { count: asset.usageCount })}</span>
                      {asset.kind === 'image' && !asset.alt.es && !asset.alt.en && (
                        <span className="text-warning">{t('noAlt')}</span>
                      )}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-line bg-white">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-line bg-cream/60 text-xs text-stone">
                  <tr>
                    <th scope="col" className="px-3 py-2 font-semibold">
                      {t('columns.file')}
                    </th>
                    <th scope="col" className="px-3 py-2 font-semibold">
                      {t('columns.dimensions')}
                    </th>
                    <th scope="col" className="px-3 py-2 font-semibold">
                      {t('columns.size')}
                    </th>
                    <th scope="col" className="px-3 py-2 font-semibold">
                      {t('columns.usage')}
                    </th>
                    <th scope="col" className="px-3 py-2 font-semibold">
                      {t('columns.uploaded')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((asset) => (
                    <tr
                      key={asset.id}
                      className={cn(
                        'border-b border-line last:border-b-0',
                        (selectedId === asset.id || openId === asset.id) && 'bg-brand-50',
                      )}
                    >
                      <td className="px-3 py-2">
                        <button
                          type="button"
                          onClick={() => choose(asset)}
                          className="flex items-center gap-3 text-left font-medium text-ink hover:underline"
                        >
                          <span className="block size-10 shrink-0 overflow-hidden rounded-md">
                            <Thumb asset={asset} base={base} />
                          </span>
                          <span className="truncate">{asset.originalName}</span>
                        </button>
                      </td>
                      <td className="px-3 py-2 whitespace-nowrap text-stone">
                        {asset.width && asset.height ? `${asset.width} × ${asset.height}` : '—'}
                      </td>
                      <td className="px-3 py-2 whitespace-nowrap text-stone">
                        {formatBytes(asset.sizeBytes, locale)}
                      </td>
                      <td className="px-3 py-2 whitespace-nowrap text-stone">
                        {t('usageCount', { count: asset.usageCount })}
                      </td>
                      <td className="px-3 py-2 whitespace-nowrap text-stone">
                        {new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(
                          new Date(asset.createdAt),
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {items.length < total && (
            <div className="flex justify-center">
              <Button
                type="button"
                variant="secondary"
                disabled={loading || loadingMore}
                onClick={() => void loadMore()}
              >
                {t('more')}
              </Button>
            </div>
          )}
        </div>
      </div>

      {mode === 'library' && opened && (
        <MediaDetails
          key={opened.id}
          asset={opened}
          base={base}
          folders={folders}
          onClose={() => setOpenId(null)}
          onSaved={(asset) => {
            rememberAssets([asset]);
            setItems((current) => current.map((item) => (item.id === asset.id ? asset : item)));
            reload();
          }}
          onDeleted={(id) => {
            setOpenId(null);
            setItems((current) => current.filter((item) => item.id !== id));
            setTotal((value) => Math.max(0, value - 1));
            reload();
          }}
        />
      )}
    </div>
  );
}

function Thumb({ asset, base }: { asset: CmsMediaAsset; base: string | null }) {
  const url = thumbUrl(asset, base);
  if (asset.kind === 'pdf') {
    return (
      <span className="flex aspect-[4/3] w-full items-center justify-center bg-cream text-stone">
        <FileText aria-hidden="true" className="size-8" />
      </span>
    );
  }
  if (!url) {
    return (
      <span className="flex aspect-[4/3] w-full items-center justify-center bg-cream text-stone">
        <ImageOff aria-hidden="true" className="size-6" />
      </span>
    );
  }
  return (
    // eslint-disable-next-line @next/next/no-img-element -- miniatura ya optimizada por la API (derivado WebP).
    <img
      src={url}
      alt=""
      loading="lazy"
      className="aspect-[4/3] w-full object-cover"
      style={{
        backgroundColor: asset.dominantColor ?? undefined,
        objectPosition:
          asset.focalX !== null && asset.focalY !== null
            ? `${asset.focalX}% ${asset.focalY}%`
            : undefined,
      }}
    />
  );
}

function FolderList({
  folders,
  current,
  onChange,
  onChanged,
  editable,
}: {
  folders: readonly CmsMediaFolder[];
  current: string;
  onChange: (id: string) => void;
  onChanged: () => void;
  editable: boolean;
}) {
  const t = useTranslations('cms.media.folders');
  const message = useActionMessage();
  const [creating, setCreating] = useState(false);
  const [name, setName] = useState('');

  const create = async () => {
    const result = await createFolderAction(name);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    setName('');
    setCreating(false);
    onChanged();
    onChange(result.value.id);
  };

  // Carpeta que se está renombrando (diálogo), o `null`.
  const [renaming, setRenaming] = useState<CmsMediaFolder | null>(null);

  const remove = async (folder: CmsMediaFolder) => {
    if (!window.confirm(t('deleteConfirm', { name: folder.name }))) return;
    const result = await deleteFolderAction(folder.id);
    if (!result.ok) toast.error(message(result));
    else {
      if (current === folder.id) onChange('');
      onChanged();
    }
  };

  const entries: Array<{ id: string; name: string; count?: number; folder?: CmsMediaFolder }> = [
    { id: '', name: t('all') },
    { id: 'root', name: t('root') },
    ...folders.map((folder) => ({
      id: folder.id,
      name: folder.name,
      count: folder.assetCount,
      folder,
    })),
  ];

  return (
    <nav aria-label={t('title')} className="space-y-2">
      <p className="text-xs font-semibold tracking-[0.12em] text-stone uppercase">{t('title')}</p>
      <ul className="space-y-0.5">
        {entries.map((entry) => (
          <li key={entry.id || 'all'} className="group flex items-center gap-1">
            <button
              type="button"
              onClick={() => onChange(entry.id)}
              aria-current={current === entry.id ? 'true' : undefined}
              className={cn(
                'flex min-h-9 flex-1 items-center gap-2 rounded-lg px-2.5 text-left text-sm transition-colors',
                current === entry.id
                  ? 'bg-night font-semibold text-cream'
                  : 'text-ink hover:bg-night/5',
              )}
            >
              {current === entry.id ? (
                <FolderOpen aria-hidden="true" className="size-4 shrink-0" />
              ) : (
                <Folder aria-hidden="true" className="size-4 shrink-0" />
              )}
              <span className="truncate">{entry.name}</span>
              {entry.count !== undefined && (
                <span className="ml-auto text-xs opacity-70">{entry.count}</span>
              )}
            </button>
            {editable && entry.folder && (
              <span className="flex opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100">
                <Button
                  type="button"
                  size="icon-sm"
                  variant="ghost"
                  aria-label={`${t('rename')}: ${entry.name}`}
                  title={t('rename')}
                  onClick={() => setRenaming(entry.folder!)}
                >
                  <Pencil />
                </Button>
                <Button
                  type="button"
                  size="icon-sm"
                  variant="ghost"
                  aria-label={`${t('delete')}: ${entry.name}`}
                  title={t('delete')}
                  onClick={() => void remove(entry.folder!)}
                >
                  <Trash2 />
                </Button>
              </span>
            )}
          </li>
        ))}
      </ul>
      {creating ? (
        <form
          className="flex gap-1.5"
          onSubmit={(event) => {
            event.preventDefault();
            void create();
          }}
        >
          <Input
            autoFocus
            value={name}
            onChange={(event) => setName(event.target.value)}
            aria-label={t('name')}
            placeholder={t('name')}
            maxLength={80}
            className="h-9"
          />
          <Button type="submit" size="sm" variant="dark" disabled={name.trim() === ''}>
            {t('create')}
          </Button>
        </form>
      ) : (
        <Button type="button" size="sm" variant="ghost" onClick={() => setCreating(true)}>
          <FolderPlus />
          {t('new')}
        </Button>
      )}
      <RenameFolderDialog
        folder={renaming}
        onClose={() => setRenaming(null)}
        onRenamed={() => {
          setRenaming(null);
          onChanged();
        }}
      />
    </nav>
  );
}

/**
 * Renombrar una carpeta (reemplaza `window.prompt`): nombre obligatorio de hasta 80 caracteres; la API vuelve a validarlo y
 * su motivo (`invalid_folder_name`…) se muestra junto al campo.
 */
function RenameFolderDialog({
  folder,
  onClose,
  onRenamed,
}: {
  folder: CmsMediaFolder | null;
  onClose: () => void;
  onRenamed: () => void;
}) {
  const t = useTranslations('cms.media.folders');
  const close = useTranslations('cms.editor');
  return (
    <Dialog
      open={folder !== null}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
    >
      <DialogContent closeLabel={close('close')}>
        <DialogHeader
          title={t('renameTitle')}
          description={folder ? t('renameDescription', { name: folder.name }) : undefined}
        />
        {/* Se vuelve a montar por carpeta: arranca con su nombre actual. */}
        {folder && (
          <RenameFolderForm
            key={folder.id}
            folder={folder}
            onCancel={onClose}
            onRenamed={onRenamed}
          />
        )}
      </DialogContent>
    </Dialog>
  );
}

function RenameFolderForm({
  folder,
  onCancel,
  onRenamed,
}: {
  folder: CmsMediaFolder;
  onCancel: () => void;
  onRenamed: () => void;
}) {
  const t = useTranslations('cms.media.folders');
  const message = useActionMessage();
  const [name, setName] = useState(folder.name);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const id = `folder-name-${folder.id}`;

  const submit = async () => {
    const next = name.trim();
    if (next === '') {
      setError(t('nameRequired'));
      return;
    }
    if (next === folder.name) {
      onCancel();
      return;
    }
    setBusy(true);
    const result = await renameFolderAction(folder.id, next);
    setBusy(false);
    if (!result.ok) {
      setError(message(result));
      return;
    }
    toast.success(t('renamed'));
    onRenamed();
  };

  return (
    <form
      className="space-y-4"
      noValidate
      onSubmit={(event) => {
        event.preventDefault();
        void submit();
      }}
    >
      <div>
        <Label htmlFor={id}>{t('name')}</Label>
        <Input
          id={id}
          value={name}
          autoFocus
          maxLength={80}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${id}-error` : undefined}
          onChange={(event) => {
            setName(event.target.value);
            setError(null);
          }}
        />
        {error && <FieldError id={`${id}-error`}>{error}</FieldError>}
      </div>
      <DialogFooter>
        <Button type="button" variant="ghost" onClick={onCancel}>
          {t('cancel')}
        </Button>
        <Button type="submit" variant="primary" disabled={busy}>
          {t('renameSubmit')}
        </Button>
      </DialogFooter>
    </form>
  );
}
