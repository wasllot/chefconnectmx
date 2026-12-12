'use client';

import '@puckeditor/core/no-external.css';
import './editor.css';
import { Puck, type Data, type Overrides } from '@puckeditor/core';
import { ArrowLeft, Eye, History, Languages, Save, Search, Send, Settings2 } from 'lucide-react';
import { useLocale, useMessages, useTranslations } from 'next-intl';
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { toast } from 'sonner';
import type {
  CmsMediaRef,
  CmsPageDetail,
  CmsPageRow,
  CmsPuckData,
} from '@/application/read-models/cms';
import { SeoPanel } from '@/components/seo/seo-panel';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Link } from '@/i18n/navigation';
import {
  editorDataAction,
  previewLinkAction,
  reloadPageAction,
  saveDraftAction,
} from '@/web/cms/actions';
import type { ContentIssue } from '@/web/cms/content';
import { puckDataOf, toEnvelope } from '@/web/cms/content';
import { publicPath } from '@/web/cms/paths';
import { toSeoDocument } from '@/web/cms/seo-document';
import type { BlockContext, CmsDynamicData } from '../blocks/context';
import { useActionMessage } from '../use-action-message';
import { createEditorConfig, type CmsTranslate } from './config';
import {
  ConflictDialog,
  IssuesPanel,
  PublishDialog,
  SettingsDialog,
  TranslateDialog,
  VersionsSheet,
  type Conflict,
} from './editor-dialogs';
import { EditorProviders, type EditorEnvironment } from './editor-context';
import { Sheet } from './sheet';
import { STATUS_TONES } from './status';

/** Espera tras el último cambio antes de autoguardar. */
const AUTOSAVE_MS = 2500;

/**
 * Insignias de estado sobre la barra oscura del editor: los tonos de `Badge` son para fondo claro (el verde de
 * «Publicada» quedaba en 3:1 sobre negro, axe: color-contrast); aquí van los colores de estado «sobre oscuro».
 */
const ON_DARK: Partial<Record<BadgeTone, string>> = {
  success: 'border-success-on-dark/30 bg-success-on-dark/10 text-success-on-dark',
  warning: 'border-warning-on-dark/30 bg-warning-on-dark/10 text-warning-on-dark',
  info: 'border-cream/25 bg-cream/10 text-cream',
  dark: 'border-cream/25 bg-transparent text-cream',
};

type SaveState = 'clean' | 'dirty' | 'saving' | 'saved' | 'error';

/** Consultas de los bloques dinámicos de un contenido (y su clave, para pedir datos solo cuando cambian). */
function dynamicQuery(data: CmsPuckData) {
  const blocks = data.content
    .filter((block) =>
      ['FeaturedAllies', 'Zones', 'Occasions', 'Reviews', 'Hero'].includes(block.type),
    )
    .map((block) => {
      const p = block.props as Record<string, unknown>;
      return {
        type: block.type,
        props: {
          allyType: p['allyType'],
          zone: p['zone'],
          limit: p['limit'],
          showZones: p['showZones'],
        } as Record<string, unknown>,
      };
    });
  return { blocks, key: JSON.stringify(blocks) };
}

interface EditorActions {
  readonly saveNow: () => Promise<boolean>;
  readonly openPreview: () => void;
  readonly openPublish: () => void;
  readonly openVersions: () => void;
  readonly openSettings: () => void;
  readonly openSeo: () => void;
  readonly openTranslate: () => void;
  readonly saving: boolean;
}

const ActionsContext = createContext<EditorActions | null>(null);

/** Acciones del editor en la barra de Puck (en móvil, Puck las pasa a su menú). */
function HeaderActions() {
  const actions = useContext(ActionsContext);
  const t = useTranslations('cms.editor');
  if (!actions) return null;
  const item = (
    label: string,
    icon: ReactNode,
    onClick: () => void,
    variant: 'ghost' | 'secondary' = 'ghost',
  ) => (
    <Button type="button" size="sm" variant={variant} onClick={onClick} title={label}>
      {icon}
      <span className="max-xl:sr-only">{label}</span>
    </Button>
  );
  return (
    <div className="flex flex-wrap items-center gap-1">
      {item(t('settings'), <Settings2 />, actions.openSettings)}
      {item(t('versions'), <History />, actions.openVersions)}
      {item(t('translate'), <Languages />, actions.openTranslate)}
      {item(t('seo'), <Search />, actions.openSeo)}
      {item(t('preview'), <Eye />, actions.openPreview)}
      <Button
        type="button"
        size="sm"
        variant="secondary"
        disabled={actions.saving}
        onClick={() => {
          void actions.saveNow().then((ok) => ok && toast.success(t('draftSaved')));
        }}
      >
        <Save />
        {t('saveDraft')}
      </Button>
      <Button type="button" size="sm" variant="primary" onClick={actions.openPublish}>
        <Send />
        {t('publish')}
      </Button>
    </div>
  );
}

/** Copia al documento del lienzo las clases de la tipografía (sin las de la capa de movimiento) y el idioma de la página. */
function FrameSetup({
  document: frame,
  locale,
  title,
  children,
}: {
  document?: Document;
  locale: string;
  /** Nombre accesible del iframe del lienzo (Puck no le pone `title`; axe: frame-title). */
  title: string;
  children: ReactNode;
}) {
  useEffect(() => {
    const element = frame?.defaultView?.frameElement;
    if (element && element.getAttribute('title') !== title) element.setAttribute('title', title);
  }, [frame, title]);

  useEffect(() => {
    if (!frame) return;
    const root = frame.documentElement;
    // Puck refleja en el lienzo los atributos del documento: sin la capa de movimiento (no corre en el iframe), las
    // secciones se verían ocultas. Se quitan sus clases cada vez que vuelvan a aparecer.
    const strip = () => {
      for (const name of ['js-motion', 'cc-intro-seen']) {
        if (root.classList.contains(name)) root.classList.remove(name);
      }
      for (const name of window.document.documentElement.classList) {
        if (name !== 'js-motion' && name !== 'cc-intro-seen' && !root.classList.contains(name)) {
          root.classList.add(name);
        }
      }
      if (root.getAttribute('lang') !== locale) root.setAttribute('lang', locale);
    };
    strip();
    const observer = new MutationObserver(strip);
    observer.observe(root, { attributes: true, attributeFilter: ['class', 'lang'] });
    return () => observer.disconnect();
  }, [frame, locale]);
  return children;
}

export interface PageEditorProps {
  readonly detail: CmsPageDetail;
  readonly media: Readonly<Record<string, CmsMediaRef>>;
  readonly mediaBaseUrl: string | null;
  readonly siteOrigin: string;
  readonly zones: readonly { readonly slug: string; readonly name: string }[];
  readonly dynamic: CmsDynamicData;
}

/**
 * Editor visual de una página (Puck a pantalla completa sobre el marco del panel): bloques del catálogo con la marca,
 * vistas móvil/tableta/escritorio, autoguardado con retardo y versión base (un 409 abre la resolución del conflicto),
 * guardar borrador, vista previa (Draft Mode), publicar/programar/despublicar/archivar, historial con restauración,
 * traducción y la pestaña SEO del módulo SEO.
 */
export function PageEditor({
  detail,
  media,
  mediaBaseUrl,
  siteOrigin,
  zones,
  dynamic,
}: PageEditorProps) {
  const cms = useTranslations('cms');
  const t = useTranslations('cms.editor');
  const pagesT = useTranslations('cms.pages');
  const uiLocale = useLocale() as 'es' | 'en';
  const message = useActionMessage();

  const initial = useMemo(() => puckDataOf(detail.draft?.content, detail.page.title), [detail]);
  const [page, setPage] = useState<CmsPageRow>(detail.page);
  const [translations, setTranslations] = useState(detail.translations);
  const [editorData, setEditorData] = useState<CmsPuckData>(initial);
  const [puckKey, setPuckKey] = useState(0);
  const [mediaMap, setMediaMap] = useState<Record<string, CmsMediaRef>>({ ...media });
  const [dynamicData, setDynamicData] = useState<CmsDynamicData>(dynamic);
  const [saveState, setSaveState] = useState<SaveState>('clean');
  const [savedAt, setSavedAt] = useState<Date | null>(null);
  const [conflict, setConflict] = useState<Conflict | null>(null);
  const [issues, setIssues] = useState<readonly ContentIssue[] | null>(null);
  const [revision, setRevision] = useState(0);
  const [open, setOpen] = useState<
    'publish' | 'versions' | 'settings' | 'seo' | 'translate' | null
  >(null);

  const dataRef = useRef<CmsPuckData>(initial);
  const savedJson = useRef(JSON.stringify(initial));
  const initialBase = detail.draft?.versionNo ?? detail.page.latestVersionNo;
  const baseRef = useRef(initialBase);
  // La versión base también como estado: el historial la muestra como «actual».
  const [baseVersion, setBaseVersion] = useState(initialBase);
  const saveRef = useRef<((autosave: boolean) => Promise<boolean>) | null>(null);
  const savingRef = useRef(false);
  const pendingRef = useRef(false);
  const timer = useRef<number | null>(null);
  const blocked = useRef(false);
  // La primera consulta de los bloques dinámicos ya viene resuelta del servidor.
  const dynamicKey = useRef(dynamicQuery(initial).key);
  const dynamicTimer = useRef<number | null>(null);

  /** Reemplaza el contenido del editor (recargar tras un conflicto, restaurar una versión). */
  const replaceContent = useCallback((next: CmsPageDetail, refs: Record<string, CmsMediaRef>) => {
    const data = puckDataOf(next.draft?.content, next.page.title);
    dataRef.current = data;
    savedJson.current = JSON.stringify(data);
    baseRef.current = next.draft?.versionNo ?? next.page.latestVersionNo;
    setBaseVersion(baseRef.current);
    blocked.current = false;
    setPage(next.page);
    setTranslations(next.translations);
    setMediaMap((current) => ({ ...current, ...refs }));
    setEditorData(data);
    setPuckKey((key) => key + 1);
    setSaveState('clean');
    setConflict(null);
    setIssues(null);
    setRevision((value) => value + 1);
  }, []);

  const save = useCallback(
    async (autosave: boolean): Promise<boolean> => {
      if (blocked.current) return false;
      if (savingRef.current) {
        pendingRef.current = true;
        return false;
      }
      const data = dataRef.current;
      const json = JSON.stringify(data);
      if (autosave && json === savedJson.current) return true;
      savingRef.current = true;
      setSaveState('saving');
      const content = toEnvelope({
        ...data,
        root: { ...data.root, props: { ...data.root.props, title: page.title } },
      });
      let result: Awaited<ReturnType<typeof saveDraftAction>>;
      try {
        result = await saveDraftAction(page.id, content, baseRef.current, autosave);
      } catch {
        // Fallo técnico (la API no respondió): se reintenta con el próximo cambio o con «Guardar borrador».
        savingRef.current = false;
        setSaveState('error');
        toast.error(t('autosaveFailed'));
        return false;
      }
      savingRef.current = false;
      if (result.ok) {
        baseRef.current = result.value.versionNo;
        setBaseVersion(result.value.versionNo);
        savedJson.current = json;
        setSavedAt(new Date());
        setIssues(null);
        setSaveState(JSON.stringify(dataRef.current) === json ? 'saved' : 'dirty');
        if (result.value.created) {
          setPage((current) => ({
            ...current,
            latestVersionNo: result.value.versionNo,
            hasUnpublishedChanges: true,
          }));
        }
      } else if (result.code === 'concurrency_conflict') {
        blocked.current = true;
        setSaveState('error');
        setConflict({
          base: Number(result.details['baseVersionNo'] ?? baseRef.current),
          current: Number(result.details['currentVersionNo'] ?? baseRef.current + 1),
        });
      } else {
        setSaveState('error');
        if (result.issues?.length) setIssues(result.issues);
        toast.error(autosave ? t('autosaveFailed') : message(result));
      }
      if (pendingRef.current) {
        pendingRef.current = false;
        void saveRef.current?.(true);
      }
      return result.ok;
    },
    [page.id, page.title, message, t],
  );
  // El autoguardado (temporizador) y el guardado pendiente llaman siempre a la versión vigente.
  useEffect(() => {
    saveRef.current = save;
  }, [save]);

  /** Datos de los bloques dinámicos cuando cambian sus consultas (con un retardo corto: el número se teclea). */
  const refreshDynamic = useCallback(
    (data: CmsPuckData) => {
      const query = dynamicQuery(data);
      if (query.key === dynamicKey.current) return;
      dynamicKey.current = query.key;
      if (dynamicTimer.current) window.clearTimeout(dynamicTimer.current);
      dynamicTimer.current = window.setTimeout(() => {
        void editorDataAction({ blocks: query.blocks, locale: page.locale }).then((result) => {
          if (result.ok && dynamicKey.current === query.key) setDynamicData(result.value);
        });
      }, 500);
    },
    [page.locale],
  );

  const onChange = useCallback(
    (data: Data) => {
      const next = data as unknown as CmsPuckData;
      dataRef.current = next;
      refreshDynamic(next);
      setRevision((value) => value + 1);
      if (JSON.stringify(next) === savedJson.current) return;
      setSaveState('dirty');
      if (timer.current) window.clearTimeout(timer.current);
      timer.current = window.setTimeout(() => void saveRef.current?.(true), AUTOSAVE_MS);
    },
    [refreshDynamic],
  );

  // Aviso al salir con cambios sin guardar.
  useEffect(() => {
    const warn = (event: BeforeUnloadEvent) => {
      if (JSON.stringify(dataRef.current) !== savedJson.current) event.preventDefault();
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, []);
  useEffect(
    () => () => {
      if (timer.current) window.clearTimeout(timer.current);
    },
    [],
  );

  /** Guarda lo pendiente (guardado manual): antes de previsualizar o publicar. */
  const flush = useCallback(async (): Promise<boolean> => {
    if (timer.current) window.clearTimeout(timer.current);
    if (JSON.stringify(dataRef.current) === savedJson.current) return true;
    return save(false);
  }, [save]);

  const openPreview = useCallback(() => {
    // La ventana se abre en el mismo gesto del clic (los bloqueadores de ventanas no la frenan) y se dirige al final.
    const target = window.open('about:blank', '_blank');
    toast.info(t('previewOpening'));
    void (async () => {
      if (!(await flush())) {
        target?.close();
        return;
      }
      const result = await previewLinkAction(page.id);
      if (!result.ok) {
        target?.close();
        toast.error(message(result));
        return;
      }
      if (target) target.location.href = result.value.url;
      else window.location.href = result.value.url;
    })();
  }, [flush, page.id, message, t]);

  const registerMedia = useCallback((ref: CmsMediaRef) => {
    setMediaMap((current) => (current[ref.id] === ref ? current : { ...current, [ref.id]: ref }));
  }, []);

  const pagePublic = publicPath(page.locale, page.path);
  const environment = useMemo<EditorEnvironment>(
    () => ({
      locale: page.locale,
      siteOrigin,
      mediaBaseUrl,
      zones,
      registerMedia,
      pagePath: pagePublic,
    }),
    [page.locale, siteOrigin, mediaBaseUrl, zones, registerMedia, pagePublic],
  );
  const blockContext = useMemo<BlockContext>(
    () => ({
      locale: page.locale,
      siteOrigin,
      mediaBaseUrl,
      media: mediaMap,
      data: dynamicData,
      editing: true,
      notices: {
        empty: cms('blocks.notices.empty'),
        embedNotAllowed: cms('blocks.notices.embedNotAllowed'),
        noAllies: cms('blocks.notices.noAllies'),
      },
    }),
    [page.locale, siteOrigin, mediaBaseUrl, mediaMap, dynamicData, cms],
  );

  const config = useMemo(
    () => createEditorConfig(cms as unknown as CmsTranslate, uiLocale, zones),
    [cms, uiLocale, zones],
  );
  const messages = useMessages();
  const dictionary = useMemo(
    () => (messages as { cms: { puck: Record<string, string> } }).cms.puck,
    [messages],
  );
  const viewports = useMemo(
    () => [
      {
        width: 390,
        height: 'auto' as const,
        label: t('viewports.mobile'),
        icon: 'Smartphone' as const,
      },
      {
        width: 834,
        height: 'auto' as const,
        label: t('viewports.tablet'),
        icon: 'Tablet' as const,
      },
      {
        width: 1440,
        height: 'auto' as const,
        label: t('viewports.desktop'),
        icon: 'Monitor' as const,
      },
    ],
    [t],
  );
  const canvasTitle = t('canvasTitle', { title: page.title || t('untitled') });
  const overrides = useMemo<Partial<Overrides>>(
    () => ({
      headerActions: () => <HeaderActions />,
      iframe: ({ children, document }) => (
        <FrameSetup document={document} locale={page.locale} title={canvasTitle}>
          {children}
        </FrameSetup>
      ),
    }),
    [page.locale, canvasTitle],
  );

  const actions = useMemo<EditorActions>(
    () => ({
      saveNow: () => flush(),
      openPreview,
      openPublish: () => setOpen('publish'),
      openVersions: () => setOpen('versions'),
      openSettings: () => setOpen('settings'),
      openSeo: () => setOpen('seo'),
      openTranslate: () => setOpen('translate'),
      saving: saveState === 'saving',
    }),
    [flush, openPreview, saveState],
  );

  const reload = useCallback(async () => {
    const result = await reloadPageAction(page.id);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    replaceContent(result.value.detail, result.value.media);
  }, [page.id, message, replaceContent]);

  const statusLabel = pagesT(`status.${page.status}`);
  const saveLabel =
    saveState === 'saving'
      ? t('saving')
      : saveState === 'dirty'
        ? t('unsaved')
        : saveState === 'error'
          ? t('autosaveFailed')
          : savedAt
            ? t('savedAt', {
                time: new Intl.DateTimeFormat(uiLocale, { timeStyle: 'short' }).format(savedAt),
              })
            : t('saved');

  return (
    <ActionsContext.Provider value={actions}>
      <EditorProviders block={blockContext} environment={environment}>
        <div className="cms-editor fixed inset-0 z-[45] flex flex-col bg-white text-ink">
          <div className="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 border-b border-line bg-night px-3 py-1.5 text-cream sm:px-4">
            <Link
              href="/admin/cms"
              className="inline-flex min-h-9 items-center gap-1.5 rounded-md px-2 text-sm font-semibold text-cream/85 hover:bg-cream/10 hover:text-cream"
            >
              <ArrowLeft aria-hidden="true" className="size-4" />
              {t('back')}
            </Link>
            <span aria-hidden="true" className="h-5 w-px bg-cream/20" />
            <p className="min-w-0 truncate text-sm font-semibold">{page.title || t('untitled')}</p>
            <Badge tone="gold" className="uppercase">
              {page.locale}
            </Badge>
            <Badge
              tone={STATUS_TONES[page.status]}
              dot
              className={ON_DARK[STATUS_TONES[page.status]]}
            >
              {statusLabel}
            </Badge>
            {page.status !== 'draft' && page.hasUnpublishedChanges && (
              <Badge tone="warning" className={ON_DARK.warning}>
                {t('unpublished')}
              </Badge>
            )}
            <p role="status" aria-live="polite" className="ml-auto text-xs text-cream/70">
              {saveLabel}
            </p>
            {page.status === 'published' && (
              <a
                href={pagePublic}
                target="_blank"
                rel="noopener noreferrer"
                className="text-xs font-semibold text-brand-300 underline-offset-4 hover:underline"
              >
                {t('viewLive')}
              </a>
            )}
          </div>

          {issues && <IssuesPanel issues={issues} onClose={() => setIssues(null)} />}

          <div className="min-h-0 flex-1">
            <Puck
              key={puckKey}
              config={config}
              data={editorData as unknown as Data}
              onChange={onChange}
              overrides={overrides}
              dictionary={dictionary}
              viewports={viewports}
              iframe={{ enabled: true, syncHostStyles: true }}
              headerTitle={page.title || t('untitled')}
              headerPath={pagePublic}
              height="100%"
            />
          </div>
        </div>

        <PublishDialog
          open={open === 'publish'}
          onOpenChange={(value) => setOpen(value ? 'publish' : null)}
          page={page}
          flush={flush}
          onChanged={(next) => setPage((current) => ({ ...current, ...next }))}
        />
        <VersionsSheet
          open={open === 'versions'}
          onOpenChange={(value) => setOpen(value ? 'versions' : null)}
          pageId={page.id}
          currentVersion={baseVersion}
          onRestored={reload}
        />
        <SettingsDialog
          // Se vuelve a montar al abrir: el formulario parte de los datos vigentes de la página.
          key={open === 'settings' ? 'settings-open' : 'settings'}
          open={open === 'settings'}
          onOpenChange={(value) => setOpen(value ? 'settings' : null)}
          page={page}
          onSaved={(next) => setPage((current) => ({ ...current, ...next }))}
        />
        <TranslateDialog
          open={open === 'translate'}
          onOpenChange={(value) => setOpen(value ? 'translate' : null)}
          page={page}
          translations={translations}
          flush={flush}
        />
        <ConflictDialog
          key={conflict ? conflict.current : 'none'}
          conflict={conflict}
          pageId={page.id}
          getMine={() => dataRef.current}
          onReload={() => void reload()}
          onKeepMine={() => {
            if (!conflict) return;
            baseRef.current = conflict.current;
            setBaseVersion(conflict.current);
            blocked.current = false;
            setConflict(null);
            void save(false);
          }}
        />
        <Sheet
          open={open === 'seo'}
          onOpenChange={(value) => setOpen(value ? 'seo' : null)}
          title={t('seoPanel.title')}
          closeLabel={t('close')}
          wide
        >
          <SeoPanel
            pageId={page.id}
            locale={page.locale}
            revision={revision}
            getDocument={() =>
              toSeoDocument(dataRef.current, {
                locale: page.locale,
                path: pagePublic,
                seoTitle: page.title,
                metaDescription: '',
                focusKeyphrase: null,
                relatedKeyphrases: [],
                cornerstone: false,
                siteHosts: [new URL(siteOrigin).hostname],
                media: mediaMap,
                mediaBaseUrl,
              })
            }
          />
        </Sheet>
      </EditorProviders>
    </ActionsContext.Provider>
  );
}
