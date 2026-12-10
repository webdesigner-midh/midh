import {
  OFFICIAL_DOMAINS,
  OFFICIAL_SECTIONS,
  OFFICIAL_SITE_OPTIONS,
  FALLBACK_TEAM,
} from '@/data/fallbackData';
import {
  GalleryPhoto,
  GalleryVideo,
} from '@/data/galleryData';
import {
  MIDHArticle,
  MIDHDocument,
  MIDHDomainInfo,
  MIDHPartner,
  MIDHProject,
  MIDHSection,
  MIDHSiteOptions,
  MIDHTeamMember,
  MIDHHeroSlide,
  PublicationCategory,
} from '@/types/wordpress';

interface WPRestRecord {
  id: number;
  slug: string;
  date?: string;
  sticky?: boolean;
  menu_order?: number;
  title?: { rendered?: string };
  excerpt?: { rendered?: string };
  content?: { rendered?: string };
  meta?: Record<string, string | undefined>;
  views?: number | string;
  featured_image_url?: string;
  yoast_head_json?: {
    og_image?: Array<{ url?: string }>;
  };
  _embedded?: {
    author?: Array<{ name?: string }>;
    'wp:featuredmedia'?: Array<{ source_url?: string }>;
    'wp:term'?: Array<Array<{ slug?: string; name?: string }>>;
  };
}

function getWordPressBaseUrl(): string {
  const envUrl = process.env.NEXT_PUBLIC_WORDPRESS_URL || process.env.NEXT_PUBLIC_WORDPRESS_API_URL || '';
  if (envUrl && !envUrl.includes('.local')) {
    return envUrl;
  }
  // En production ou par défaut si non configuré / si ancienne valeur .local
  return 'https://cms.midh-ci.org';
}

const WORDPRESS_URL = getWordPressBaseUrl();

function decodeHtml(html?: string): string {
  if (!html) return '';
  return html
    .replace(/&#x([0-9a-fA-F]+);/g, (_, hex) => {
      const code = parseInt(hex, 16);
      return Number.isFinite(code) ? String.fromCodePoint(code) : '';
    })
    .replace(/&#(\d+);/g, (_, dec) => {
      const code = parseInt(dec, 10);
      return Number.isFinite(code) ? String.fromCodePoint(code) : '';
    })
    .replace(/&rsquo;/g, '’')
    .replace(/&lsquo;/g, '‘')
    .replace(/&ldquo;/g, '“')
    .replace(/&rdquo;/g, '”')
    .replace(/&laquo;/g, '«')
    .replace(/&raquo;/g, '»')
    .replace(/&ndash;/g, '–')
    .replace(/&mdash;/g, '—')
    .replace(/&nbsp;/g, ' ')
    .replace(/&hellip;/g, '…')
    .replace(/&quot;/g, '"')
    .replace(/&apos;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&amp;/g, '&');
}

function stripHtmlAndDecode(html?: string): string {
  if (!html) return '';
  return decodeHtml(html.replace(/<[^>]+>/g, ' '))
    .replace(/\s+/g, ' ')
    .trim();
}

function sanitizeUrl(url?: string): string {
  if (!url) return '';
  return url
    .replace(/http:\/\/midh-cms\.local/g, 'https://cms.midh-ci.org')
    .replace(/\\+$/, '');
}

/**
 * Résout de manière fiable l'image mise en avant d'un contenu WordPress,
 * même lorsque l'endpoint /wp/v2/media renvoie 401 sur une pièce jointe CPT.
 */
function resolveFeaturedImage(record: WPRestRecord, fallbackMetaUrl?: string): string {
  const fromPluginField = record.featured_image_url;
  const fromEmbedded = record._embedded?.['wp:featuredmedia']?.[0]?.source_url;
  const fromYoast = record.yoast_head_json?.og_image?.[0]?.url;

  let fromContent = '';
  if (!fromPluginField && !fromEmbedded && !fallbackMetaUrl && !fromYoast && record.content?.rendered) {
    const match = record.content.rendered.match(/<img[^>]+src=["']([^"']+)["']/i);
    if (match?.[1]) {
      fromContent = match[1];
    }
  }

  return sanitizeUrl(fromPluginField || fromEmbedded || fallbackMetaUrl || fromYoast || fromContent || '');
}

/**
 * Effectue un appel sécurisé vers l'API REST WordPress avec timeout et gestion gracieuse d'erreur
 */
async function fetchWordPressAPI<T>(endpoint: string, options?: RequestInit): Promise<T | null> {
  if (!WORDPRESS_URL) {
    return null;
  }

  // Nettoyage de l'URL de base pour supporter aussi bien https://cms.midh-ci.org que https://cms.midh-ci.org/wp-json
  const cleanBase = WORDPRESS_URL.replace(/\/+$/, '').replace(/\/wp-json\/?$/, '');
  const cleanEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
  const url = `${cleanBase}${cleanEndpoint}`;

  // Cache ISR court (60s) + tag 'wordpress' invalidé instantanément par le webhook /api/revalidate
  const cacheConfig =
    options?.cache === 'no-store'
      ? { cache: 'no-store' as const }
      : { next: { revalidate: 60, tags: ['wordpress'] } };

  try {
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 12000); // 12s timeout pour hébergement mutualisé LWS

    const res = await fetch(url, {
      ...options,
      signal: controller.signal,
      ...cacheConfig,
      headers: {
        'Accept': 'application/json',
        ...(options?.headers || {}),
      },
    });

    clearTimeout(timeoutId);

    if (!res.ok) {
      console.warn(`[WordPress API] Erreur HTTP ${res.status} sur ${endpoint}`);
      return null;
    }

    return (await res.json()) as T;
  } catch (error) {
    console.warn('[WordPress API] Impossible de joindre endpoint:', endpoint, (error as Error).message);
    return null;
  }
}

/**
 * Récupère les options globales et coordonnées du MIDH
 */
export async function getSiteOptions(): Promise<MIDHSiteOptions> {
  const wpOptions = await fetchWordPressAPI<Partial<MIDHSiteOptions>>('/wp-json/midh/v1/options');
  if (wpOptions && wpOptions.organizationName) {
    return {
      ...OFFICIAL_SITE_OPTIONS,
      ...wpOptions,
      socialLinks: {
        ...OFFICIAL_SITE_OPTIONS.socialLinks,
        ...(wpOptions.socialLinks || {}),
      },
      institutional: {
        ...OFFICIAL_SITE_OPTIONS.institutional,
        ...(wpOptions.institutional || {}),
        presidentWord: {
          ...OFFICIAL_SITE_OPTIONS.institutional?.presidentWord,
          ...(wpOptions.institutional?.presidentWord || {}),
        },
      },
    };
  }
  return OFFICIAL_SITE_OPTIONS;
}

/**
 * Récupère les domaines d'intervention officiels
 */
export async function getInterventionDomains(): Promise<MIDHDomainInfo[]> {
  const wpDomains = await fetchWordPressAPI<MIDHDomainInfo[]>('/wp-json/midh/v1/domains');
  if (wpDomains && Array.isArray(wpDomains) && wpDomains.length > 0) {
    return wpDomains;
  }
  return OFFICIAL_DOMAINS;
}

/**
 * Récupère les projets et actions de terrain
 */
export async function getProjects(): Promise<MIDHProject[]> {
  const wpProjects = await fetchWordPressAPI<WPRestRecord[]>('/wp-json/wp/v2/midh_project?_embed&per_page=20');
  
  if (wpProjects && Array.isArray(wpProjects)) {
    return wpProjects.map((item) => {
      const rawContent = item.content?.rendered || '';
      const decodedExcerpt = stripHtmlAndDecode(item.excerpt?.rendered);
      const decodedContentText = stripHtmlAndDecode(rawContent);
      const cleanExcerpt =
        decodedExcerpt ||
        (decodedContentText.slice(0, 200) + (decodedContentText.length > 200 ? '…' : '')) ||
        '';

      return {
        id: item.id,
        title: decodeHtml(item.title?.rendered || 'Projet sans titre'),
        slug: item.slug,
        excerpt: cleanExcerpt,
        content: rawContent,
        coverImage: resolveFeaturedImage(item, item.meta?.cover_image),
        status: (item.meta?.status as MIDHProject['status']) || 'actif',
        statusLabel: decodeHtml(item.meta?.status_label || 'Projet actif'),
        domain: item.meta?.domain || 'bonne-gouvernance',
        period: decodeHtml(item.meta?.period || ''),
        location: decodeHtml(item.meta?.location || ''),
        order: item.menu_order || 0,
      };
    });
  }

  return [];
}

/**
 * Récupère un projet par son slug
 */
export async function getProjectBySlug(slug: string): Promise<MIDHProject | null> {
  const projects = await getProjects();
  const found = projects.find((p) => p.slug === slug);
  if (found) {
    return found;
  }

  // Si pas encore présent dans la liste paginée, interroger directement l'API WordPress par slug
  const wpProjects = await fetchWordPressAPI<WPRestRecord[]>(
    `/wp-json/wp/v2/midh_project?slug=${encodeURIComponent(slug)}&_embed`
  );
  if (wpProjects && Array.isArray(wpProjects) && wpProjects.length > 0) {
    const item = wpProjects[0];
    const rawContent = item.content?.rendered || '';
    const decodedExcerpt = stripHtmlAndDecode(item.excerpt?.rendered);
    const decodedContentText = stripHtmlAndDecode(rawContent);
    const cleanExcerpt =
      decodedExcerpt ||
      (decodedContentText.slice(0, 200) + (decodedContentText.length > 200 ? '…' : '')) ||
      '';

    return {
      id: item.id,
      title: decodeHtml(item.title?.rendered || 'Projet sans titre'),
      slug: item.slug,
      excerpt: cleanExcerpt,
      content: rawContent,
      coverImage: resolveFeaturedImage(item, item.meta?.cover_image),
      status: (item.meta?.status as MIDHProject['status']) || 'actif',
      statusLabel: decodeHtml(item.meta?.status_label || 'Projet actif'),
      domain: item.meta?.domain || 'bonne-gouvernance',
      period: decodeHtml(item.meta?.period || ''),
      location: decodeHtml(item.meta?.location || ''),
      order: item.menu_order || 0,
    };
  }

  return null;
}

/**
 * Récupère les actualités, communiqués et déclarations
 */
export async function getArticles(category?: PublicationCategory): Promise<MIDHArticle[]> {
  let endpoint = '/wp-json/wp/v2/posts?_embed&per_page=20';
  if (category && category !== 'tous') {
    // Si la catégorie est spécifiée, on tente de filtrer
    endpoint += `&category_slug=${encodeURIComponent(category)}`;
  }

  const wpPosts = await fetchWordPressAPI<WPRestRecord[]>(endpoint);

  // Si WordPress a répondu avec succès (y compris un tableau vide si l'administrateur a supprimé tous les articles)
  if (wpPosts && Array.isArray(wpPosts)) {
    if (wpPosts.length === 0) {
      // Aucun article publié sur le CMS : ne JAMAIS afficher d'articles fictifs de remplacement
      return [];
    }

    const mapped = wpPosts.map((post) => {
      const catSlug = post._embedded?.['wp:term']?.[0]?.[0]?.slug || 'actualites';
      const catName = post._embedded?.['wp:term']?.[0]?.[0]?.name || 'Actualité';
      const postDate = post.date || new Date().toISOString();
      const dateObj = new Date(postDate);
      const formattedDate = dateObj.toLocaleDateString('fr-FR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
      });

      const postViews = post.views !== undefined
        ? Number(post.views)
        : (post.meta?.midh_post_views ? Number(post.meta.midh_post_views) : 0);

      return {
        id: post.id,
        title: decodeHtml(post.title?.rendered || 'Sans titre'),
        slug: post.slug,
        excerpt: stripHtmlAndDecode(post.excerpt?.rendered),
        content: post.content?.rendered || '',
        featuredImage: resolveFeaturedImage(post),
        date: postDate,
        formattedDate,
        author: decodeHtml(post._embedded?.author?.[0]?.name || 'MIDH'),
        category: (catSlug as PublicationCategory) || 'actualites',
        categoryLabel: decodeHtml(catName),
        isFeatured: post.sticky || false,
        views: postViews,
      };
    });

    if (category && category !== 'tous') {
      return mapped.filter((a) => a.category === category);
    }
    return mapped;
  }

  // Si l'API WordPress est inaccessible ou vide, retourner une liste vide (zéro article fictif)
  return [];
}

/**
 * Récupère un article par son slug
 */
export async function getArticleBySlug(slug: string): Promise<MIDHArticle | null> {
  const articles = await getArticles();
  const found = articles.find((a) => a.slug === slug);
  if (found) {
    return found;
  }

  // Si pas encore présent dans la liste paginée, interroger directement par slug
  const wpPost = await fetchWordPressAPI<WPRestRecord[]>(`/wp-json/wp/v2/posts?slug=${encodeURIComponent(slug)}&_embed`);
  if (wpPost && Array.isArray(wpPost) && wpPost.length > 0) {
    const post = wpPost[0];
    const catSlug = post._embedded?.['wp:term']?.[0]?.[0]?.slug || 'actualites';
    const catName = post._embedded?.['wp:term']?.[0]?.[0]?.name || 'Actualité';
    const postDate = post.date || new Date().toISOString();
    const postViews = post.views !== undefined
      ? Number(post.views)
      : (post.meta?.midh_post_views ? Number(post.meta.midh_post_views) : 0);

    return {
      id: post.id,
      title: decodeHtml(post.title?.rendered || 'Sans titre'),
      slug: post.slug,
      excerpt: stripHtmlAndDecode(post.excerpt?.rendered),
      content: post.content?.rendered || '',
      featuredImage: resolveFeaturedImage(post),
      date: postDate,
      formattedDate: new Date(postDate).toLocaleDateString('fr-FR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
      }),
      author: decodeHtml(post._embedded?.author?.[0]?.name || 'MIDH'),
      category: (catSlug as PublicationCategory) || 'actualites',
      categoryLabel: decodeHtml(catName),
      isFeatured: post.sticky || false,
      views: postViews,
    };
  }

  return null;
}

/**
 * Enregistre et incrémente une vue d'article auprès de l'API WordPress MIDH
 */
export async function recordArticleView(articleId: number | string): Promise<{ success: boolean; views?: number }> {
  const cleanId = typeof articleId === 'string' ? parseInt(articleId, 10) : articleId;
  if (!cleanId || isNaN(cleanId)) {
    return { success: false };
  }

  try {
    const res = await fetchWordPressAPI<{ success: boolean; id: number; views: number }>(
      `/wp-json/midh/v1/articles/${cleanId}/view`,
      {
        method: 'POST',
      }
    );
    if (res && res.success) {
      return { success: true, views: res.views };
    }
  } catch (err) {
    console.error('Erreur lors de l\'enregistrement de la vue :', err);
  }
  return { success: false };
}

/**
 * Récupère le nombre actuel de vues d'un article auprès de l'API WordPress MIDH
 */
export async function getArticleViews(articleId: number | string): Promise<{ success: boolean; views: number }> {
  const cleanId = typeof articleId === 'string' ? parseInt(articleId, 10) : articleId;
  if (!cleanId || isNaN(cleanId)) {
    return { success: false, views: 0 };
  }

  try {
    const res = await fetchWordPressAPI<{ success: boolean; id: number; views: number }>(
      `/wp-json/midh/v1/articles/${cleanId}/view`,
      {
        method: 'GET',
      }
    );
    if (res && res.success && typeof res.views === 'number') {
      return { success: true, views: res.views };
    }
  } catch {
    // Fallback: interroger le post directement si GET /view n'est pas encore actif
    try {
      const post = await fetchWordPressAPI<{ id: number; views?: number; meta?: { midh_post_views?: number } }>(
        `/wp-json/wp/v2/posts/${cleanId}`
      );
      if (post) {
        const v = post.views !== undefined
          ? Number(post.views)
          : (post.meta?.midh_post_views ? Number(post.meta.midh_post_views) : 0);
        return { success: true, views: v };
      }
    } catch {
      // Ignorer les erreurs réseau pour le fallback
    }
  }
  return { success: false, views: 0 };
}

/**
 * Récupère les documents institutionnels et rapports PDF
 */
export async function getDocuments(): Promise<MIDHDocument[]> {
  // 1. Tente d'abord l'endpoint optimisé MIDH Core
  const customDocs = await fetchWordPressAPI<MIDHDocument[]>('/wp-json/midh/v1/documents');
  if (customDocs && Array.isArray(customDocs)) {
    return customDocs.map((doc) => ({
      ...doc,
      title: decodeHtml(doc.title),
      excerpt: decodeHtml(doc.excerpt),
      fileUrl: sanitizeUrl(doc.fileUrl),
    }));
  }

  // 2. Tente l'endpoint REST standard WP CPT
  const wpDocs = await fetchWordPressAPI<WPRestRecord[]>('/wp-json/wp/v2/midh_document?_embed&per_page=50');
  if (wpDocs && Array.isArray(wpDocs)) {
    return wpDocs.map((doc) => ({
      id: doc.id,
      title: decodeHtml(doc.title?.rendered || 'Document'),
      slug: doc.slug,
      excerpt: stripHtmlAndDecode(doc.excerpt?.rendered),
      fileUrl: sanitizeUrl(doc.meta?.file_url || '#'),
      fileSize: doc.meta?.file_size || 'PDF',
      fileFormat: doc.meta?.file_format || 'PDF',
      category: (doc.meta?.category as MIDHDocument['category']) || 'rapport_annuel',
      categoryLabel: decodeHtml(doc.meta?.category_label || 'Rapport annuel'),
      publicationDate: doc.meta?.publication_date || '',
    }));
  }

  return [];
}

/**
 * Récupère les membres de l'équipe et l'organigramme
 */
export async function getTeamMembers(): Promise<MIDHTeamMember[]> {
  // 1. Tenter d'abord l'endpoint dédié /wp-json/midh/v1/team
  const customTeam = await fetchWordPressAPI<Array<{
    id: number;
    fullName: string;
    role: string;
    photoUrl: string;
    biography: string;
    mandateStatus: 'actuel' | 'ancien';
    mandatePeriod: string;
    email?: string;
    linkedin?: string;
    twitter?: string;
    order: number;
  }>>('/wp-json/midh/v1/team');

  if (customTeam && Array.isArray(customTeam) && customTeam.length > 0) {
    const validMembers = customTeam.filter((m) => m && m.fullName && !m.fullName.toLowerCase().includes('test responsable'));
    if (validMembers.length > 0) {
      return validMembers.map((m) => ({
        id: m.id,
        fullName: decodeHtml(m.fullName || 'Membre du MIDH'),
        role: m.role || 'Membre de la Direction',
        photoUrl: sanitizeUrl(m.photoUrl || ''),
        biography: decodeHtml(m.biography || ''),
        email: m.email || '',
        linkedin: m.linkedin || '',
        twitter: m.twitter || '',
        order: m.order || 0,
        mandateStatus: (m.mandateStatus === 'ancien' ? 'ancien' : 'actuel') as 'actuel' | 'ancien',
        mandatePeriod: m.mandatePeriod || '',
      })).sort((a, b) => {
        const orderA = a.order > 0 ? a.order : 999;
        const orderB = b.order > 0 ? b.order : 999;
        return orderA - orderB;
      });
    }
  }

  // 2. Si aucun membre dans WordPress ou endpoint vide, renvoyer les 12 membres officiels
  return FALLBACK_TEAM;
}

/**
 * Récupère les partenaires institutionnels
 */
export async function getPartners(): Promise<MIDHPartner[]> {
  const wpPartners = await fetchWordPressAPI<WPRestRecord[]>('/wp-json/wp/v2/midh_partner?_embed&per_page=50');

  if (wpPartners && Array.isArray(wpPartners)) {
    return wpPartners.map((p) => {
      const resolvedImg = resolveFeaturedImage(p, p.meta?.featured_image || p.meta?.logo_url);
      const cleanExcerpt = stripHtmlAndDecode(p.excerpt?.rendered) || decodeHtml(p.meta?.description || '');

      return {
        id: p.id,
        name: decodeHtml(p.title?.rendered || 'Partenaire'),
        slug: p.slug || `partenaire-${p.id}`,
        logoUrl: sanitizeUrl(p.meta?.logo_url || resolvedImg),
        featuredImage: resolvedImg,
        type: (p.meta?.type as MIDHPartner['type']) || 'technique',
        typeLabel: decodeHtml(p.meta?.type_label || (p.meta?.type === 'bailleur' ? 'Bailleur Institutionnel' : p.meta?.type === 'societe_civile' ? 'Société Civile' : 'Partenaire Technique')),
        websiteUrl: p.meta?.website_url,
        description: cleanExcerpt || decodeHtml(p.meta?.description),
        excerpt: cleanExcerpt,
        content: p.content?.rendered || '',
        order: p.menu_order || 0,
      };
    });
  }

  return [];
}

/**
 * Récupère un partenaire spécifique par son slug
 */
export async function getPartnerBySlug(slug: string): Promise<MIDHPartner | null> {
  // 1. Chercher d'abord dans la liste de tous les partenaires
  const partners = await getPartners();
  const found = partners.find((p) => p.slug === slug || String(p.id) === slug);
  if (found) {
    return found;
  }

  // 2. Si pas encore présent, interroger directement l'API WordPress par slug
  const wpPartners = await fetchWordPressAPI<WPRestRecord[]>(`/wp-json/wp/v2/midh_partner?slug=${encodeURIComponent(slug)}&_embed`);

  if (wpPartners && Array.isArray(wpPartners) && wpPartners.length > 0) {
    const p = wpPartners[0];
    const resolvedImg = resolveFeaturedImage(p, p.meta?.featured_image || p.meta?.logo_url);
    const cleanExcerpt = stripHtmlAndDecode(p.excerpt?.rendered) || decodeHtml(p.meta?.description || '');

    return {
      id: p.id,
      name: decodeHtml(p.title?.rendered || 'Partenaire'),
      slug: p.slug || `partenaire-${p.id}`,
      logoUrl: sanitizeUrl(p.meta?.logo_url || resolvedImg),
      featuredImage: resolvedImg,
      type: (p.meta?.type as MIDHPartner['type']) || 'technique',
      typeLabel: decodeHtml(p.meta?.type_label || (p.meta?.type === 'bailleur' ? 'Bailleur Institutionnel' : p.meta?.type === 'societe_civile' ? 'Société Civile' : 'Partenaire Technique')),
      websiteUrl: p.meta?.website_url,
      description: cleanExcerpt || decodeHtml(p.meta?.description),
      excerpt: cleanExcerpt,
      content: p.content?.rendered || '',
      order: p.menu_order || 0,
    };
  }

  return null;
}

/**
 * Récupère les sections et sous-sections régionales
 */
export async function getSections(): Promise<MIDHSection[]> {
  const wpSections = await fetchWordPressAPI<MIDHSection[]>('/wp-json/midh/v1/sections');
  if (wpSections && Array.isArray(wpSections) && wpSections.length > 0) {
    return wpSections;
  }
  return OFFICIAL_SECTIONS;
}

/**
 * Récupère les diapositives dynamiques du Carrousel d'Accueil
 */
export async function getHeroSlides(): Promise<MIDHHeroSlide[]> {
  const wpSlides = await fetchWordPressAPI<MIDHHeroSlide[]>('/wp-json/midh/v1/slides');
  if (wpSlides && Array.isArray(wpSlides) && wpSlides.length > 0) {
    const valid = wpSlides.map((s) => ({
      ...s,
      title: decodeHtml(s.title),
      image: sanitizeUrl(s.image),
    })).filter((s) => s.title && s.image);
    if (valid.length > 0) {
      return valid;
    }
  }
  return [];
}

export interface WordPressGalleryResponse {
  photos: Array<{
    id: number | string;
    title: string;
    category?: string;
    image?: string;
    date?: string;
    location?: string;
    description?: string;
    show_on_home?: boolean;
  }>;
  videos: Array<{
    id: number | string;
    title: string;
    video_url?: string;
    video_embed?: string;
    youtube_id?: string;
    thumbnail?: string;
    date?: string;
    duration?: string;
    source?: string;
    description?: string;
    location?: string;
    category?: string;
  }>;
  homeSlides: Array<{
    id: number | string;
    title: string;
    category?: string;
    image?: string;
    date?: string;
    location?: string;
    description?: string;
  }>;
}

/**
 * Récupère les photos et vidéos de la médiathèque depuis WordPress
 */
export async function getGalleryData(): Promise<{
  photos: GalleryPhoto[];
  videos: GalleryVideo[];
  homePhotos: GalleryPhoto[];
}> {
  const wpData = await fetchWordPressAPI<WordPressGalleryResponse>('/wp-json/midh/v1/gallery');

  if (wpData && (wpData.photos?.length > 0 || wpData.videos?.length > 0)) {
    const photos: GalleryPhoto[] = (wpData.photos || [])
      .filter((p) => p.image && p.image.trim().length > 0)
      .map((p, idx) => ({
        id: String(p.id || `wp-p-${idx}`),
        title: decodeHtml(p.title),
        category: p.category || 'terrain',
        categoryLabel: p.category || 'Action de terrain',
        imageUrl: sanitizeUrl(p.image),
        date: p.date || '',
        location: p.location || 'Côte d’Ivoire',
        description: decodeHtml(p.description || ''),
        showOnHome: p.show_on_home !== false,
      }));

    const videos: GalleryVideo[] = (wpData.videos || []).map((v, idx) => ({
      id: String(v.id || `wp-v-${idx}`),
      title: decodeHtml(v.title),
      category: v.category || 'reportage',
      categoryLabel: v.category || 'Reportage officiel',
      videoUrl: v.video_url || '',
      videoEmbed: v.video_embed || '',
      youtubeId: v.youtube_id || '',
      thumbnail: sanitizeUrl(v.thumbnail),
      date: v.date || '',
      duration: v.duration || 'Vidéo',
      source: v.source || 'YouTube',
      description: decodeHtml(v.description || ''),
    }));

    const homePhotos = photos.filter((p) => p.showOnHome);

    return {
      photos,
      videos,
      homePhotos: homePhotos.length > 0 ? homePhotos : photos.slice(0, 6),
    };
  }

  return {
    photos: [],
    videos: [],
    homePhotos: [],
  };
}

/**
 * Enregistre un abonné à la newsletter dans WordPress
 */
export async function subscribeNewsletterInWordPress(email: string): Promise<{ success: boolean; message?: string }> {
  try {
    const res = await fetchWordPressAPI<{ success: boolean; message?: string }>('/wp-json/midh/v1/newsletter/subscribe', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({ email }),
    });

    if (res && res.success) {
      return { success: true, message: res.message };
    }
    return { success: false, message: res?.message || 'Erreur d\'enregistrement WordPress' };
  } catch (error) {
    console.warn('[WordPress Newsletter] Erreur:', (error as Error).message);
    return { success: false, message: (error as Error).message };
  }
}

export interface VolunteerSubmissionPayload {
  nom: string;
  prenom: string;
  email: string;
  phone: string;
  location: string;
  domain?: string;
  availability?: string;
  message?: string;
}

export async function submitVolunteerInWordPress(payload: VolunteerSubmissionPayload): Promise<{ success: boolean; message?: string; id?: number }> {
  try {
    const res = await fetchWordPressAPI<{ success: boolean; message?: string; id?: number }>('/wp-json/midh/v1/volunteers/submit', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(payload),
    });

    if (res && res.success) {
      return { success: true, message: res.message, id: res.id };
    }
    return { success: false, message: res?.message || 'Erreur d\'enregistrement WordPress' };
  } catch (error) {
    console.warn('[WordPress Volunteer] Erreur:', (error as Error).message);
    return { success: false, message: (error as Error).message };
  }
}

export interface WordPressDonationPayload {
  reference: string;
  donorName: string;
  donorType?: 'particulier' | 'organisation';
  representativeName?: string;
  donorEmail?: string;
  donorPhone?: string;
  amount: number | string;
  currency?: string;
  paymentMethod?: string;
  status?: string;
}

/**
 * Enregistre un don complété dans l'Historique des Dons de WordPress
 */
export async function recordDonationInWordPress(
  payload: WordPressDonationPayload
): Promise<{ success: boolean; message?: string }> {
  try {
    const bridgeKey =
      process.env.MIDH_WP_BRIDGE_SECRET?.trim() ||
      process.env.REVALIDATE_SECRET_TOKEN?.trim() ||
      '';

    const headers: Record<string, string> = {
      'Content-Type': 'application/json',
    };
    if (bridgeKey) {
      headers['X-MIDH-Key'] = bridgeKey;
    }

    const res = await fetchWordPressAPI<{ success: boolean; message?: string }>('/wp-json/midh/v1/donations/record', {
      method: 'POST',
      headers,
      body: JSON.stringify(payload),
    });

    if (res && res.success) {
      return { success: true, message: res.message };
    }
    return { success: false, message: res?.message || 'Erreur d\'enregistrement du don dans WordPress' };
  } catch (error) {
    console.warn('[WordPress Donation] Erreur:', (error as Error).message);
    return { success: false, message: (error as Error).message };
  }
}

