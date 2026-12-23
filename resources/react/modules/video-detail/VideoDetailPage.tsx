import { useEffect, useMemo, useRef, useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Calendar, Check, ChevronDown, Clock, Code2, Copy, Eye, ListVideo, Lock, MessageCircle, Play, Share2, Star, Tv, UsersRound } from 'lucide-react'

import { AppHeader } from '@/components/AppHeader'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { AdBannerSlider } from '@/components/AdBannerSlider'
import { MediaThumbnail } from '@/components/MediaThumbnail'
import { PlayerBackButton } from '@/components/PlayerBackButton'
import { useBranding } from '@/lib/branding'
import { isNativeIosApp } from '@/lib/native-platform'
import type { MediaItem } from '@/modules/home/types'
import { loadOnDemandProfile } from '@/modules/ondemand/ondemandApi'
import { ChannelRating } from '@/modules/ondemand/ChannelRating'
import { PublicPage } from '@/modules/public/PublicPage'
import { VideoJsPlayer } from './VideoJsPlayer'
import { loadContentStats, loadEmbeddedVideoDetail, loadVideoAds, loadVideoDetail, trackVideoPlay, trackVideoView, updateWatchTime, type ContentStats, type VideoAd } from './videoDetailApi'

type AuthorChannel = {
  id?: number | string
  name?: string
  username?: string
  avatar?: string
  avatar_image_url?: string
}

type ShareIconProps = {
  className?: string
}

type VideoDetail = MediaItem & {
  author_channels?: AuthorChannel[]
  categories?: Array<{ id?: number | string; name?: string; slug?: string }>
  genres?: Array<{ id?: number | string; name?: string; slug?: string }>
  is_restricted?: boolean | number
  has_content_access?: boolean | number | null
  is_premium?: boolean | number | null
  show_premium_badge?: boolean | number | null
  is_pay_per_view?: boolean
  is_purchased?: boolean
  price?: string | number
  discounted_price?: string | number
  plan_id?: string | number | null
  plan_level?: string | number | null
  required_plan_level?: string | number | null
  required_plan_name?: string | null
  current_plan_level?: string | number | null
  release_date?: string | null
  more_items?: MediaItem[]
  video_upload_type?: string | null
  video_url_input?: string | null
  trailer_url?: string | null
  trailer_url_type?: string | null
  video_links?: Array<{
    url?: string | null
    server_url?: string | null
    quality?: string | null
    url_type?: string | null
  }> | null
  ondemand_channel_context?: {
    id?: number | string
    name?: string
    username?: string
    url?: string
  }
  playlist_context?: {
    id?: number | string
    name?: string
    author_channel_id?: number | string
  } | null
}

export function VideoDetailPage() {
  const slug = getSlugFromPath()
  const ondemandChannel = getQueryValue('ondemand_channel')
  const playlistId = getQueryValue('playlist')
  const autoplay = getQueryValue('autoplay') === '1'
  const [playId, setPlayId] = useState<number | null>(null)
  const [playTrigger, setPlayTrigger] = useState(0)
  const [copiedShareUrl, setCopiedShareUrl] = useState(false)
  const [copiedEmbedCode, setCopiedEmbedCode] = useState(false)
  const [copiedPlaylistEmbedCode, setCopiedPlaylistEmbedCode] = useState(false)
  const playIdRef = useRef<number | null>(null)
  const lastWatchUpdateRef = useRef(0)
  const trackedViewKeyRef = useRef<string | null>(null)

  useEffect(() => {
    playIdRef.current = playId
  }, [playId])

  const videoQuery = useQuery({
    queryKey: ['video-detail', slug, ondemandChannel],
    queryFn: () => loadVideoDetail(slug, ondemandChannel),
    enabled: Boolean(slug),
  })
  const video = videoQuery.data as VideoDetail | null | undefined
  const videoId = video?.id
  const channelId = video?.ondemand_channel_context?.id ?? ondemandChannel
  const channelUsername = video?.ondemand_channel_context?.username
  const channelRatingUsername = video?.author_channels?.[0]?.username ?? channelUsername ?? ''
  const detectedPlaylistId = video?.playlist_context?.id ? String(video.playlist_context.id) : null
  const effectivePlaylistId = playlistId || detectedPlaylistId
  const shouldLoadPlaylistContext = Boolean(channelUsername && (effectivePlaylistId || channelId))
  const statsContentType = 'video'
  const playlistQuery = useQuery({
    queryKey: ['ondemand-playlist-context', channelUsername, effectivePlaylistId],
    queryFn: () => loadOnDemandProfile(channelUsername as string),
    enabled: shouldLoadPlaylistContext,
    staleTime: 60_000,
  })
  const playlistVideos = useMemo(() => {
    const playlists = playlistQuery.data?.playlists ?? []
    const playlist = effectivePlaylistId
      ? playlists.find((item) => String(item.id) === String(effectivePlaylistId))
      : null

    return playlist?.videos ?? playlistQuery.data?.videos ?? []
  }, [effectivePlaylistId, playlistQuery.data?.playlists, playlistQuery.data?.videos])
  const activePlaylist = useMemo(() => {
    const playlists = playlistQuery.data?.playlists ?? []

    if (effectivePlaylistId) {
      return playlists.find((item) => String(item.id) === String(effectivePlaylistId)) ?? null
    }

    if (!playlistQuery.data?.videos.length) return null

    return {
      id: `channel:${channelId ?? channelUsername ?? 'ondemand'}`,
      name: video?.ondemand_channel_context?.name ? `${video.ondemand_channel_context.name} Playlist` : 'On Demand Playlist',
      videos: playlistQuery.data.videos,
    }
  }, [channelId, channelUsername, effectivePlaylistId, playlistQuery.data?.playlists, playlistQuery.data?.videos, video?.ondemand_channel_context?.name])
  const currentPlaylistIndex = useMemo(() => {
    if (!video?.id || playlistVideos.length === 0) return -1

    return playlistVideos.findIndex((item) => String(item.id) === String(video.id) || item.slug === video.slug)
  }, [playlistVideos, video?.id, video?.slug])
  const nextPlaylistVideo = useMemo(() => {
    if (currentPlaylistIndex < 0 || currentPlaylistIndex >= playlistVideos.length - 1) return null

    return playlistVideos[currentPlaylistIndex + 1] ?? null
  }, [currentPlaylistIndex, playlistVideos])
  const adsQuery = useQuery({
    queryKey: ['video-ads', videoId],
    queryFn: () => loadVideoAds(videoId as string | number),
    enabled: Boolean(videoId),
    staleTime: 30_000,
  })
  const statsQuery = useQuery({
    queryKey: ['content-stats', statsContentType, videoId],
    queryFn: () => loadContentStats(statsContentType, videoId as string | number),
    enabled: Boolean(videoId),
    staleTime: 30_000,
  })
  const contentStats = statsQuery.data as ContentStats | null | undefined
  const ads = adsQuery.data ?? { vast: [], custom: [] }
  const trackViewMutation = useMutation({
    mutationFn: ({ nextVideo, nextChannelId }: { nextVideo: VideoDetail; nextChannelId?: string | number | null }) => (
      trackVideoView(nextVideo, nextChannelId, { surface: 'watch', watchedChannelId: ondemandChannel })
    ),
    onSuccess: () => {
      statsQuery.refetch().catch(() => undefined)
    },
  })
  const trackPlayMutation = useMutation({
    mutationFn: ({ nextVideo, nextChannelId }: { nextVideo: VideoDetail; nextChannelId?: string | number | null }) => (
      trackVideoPlay(nextVideo, nextChannelId, { surface: 'watch', watchedChannelId: ondemandChannel })
    ),
    onSuccess: (result) => {
      if (result?.play_id) setPlayId(result.play_id)
    },
  })
  const updateWatchTimeMutation = useMutation({
    mutationFn: ({ nextPlayId, seconds }: { nextPlayId: number; seconds: number }) => updateWatchTime(nextPlayId, seconds),
  })

  useEffect(() => {
    if (!video?.id) return

    const viewKey = `${video.id}:${channelId ?? 'video'}`
    if (trackedViewKeyRef.current === viewKey) return

    trackedViewKeyRef.current = viewKey
    trackViewMutation.mutate({ nextVideo: video, nextChannelId: channelId })
  }, [channelId, trackViewMutation, video])

  const related = video?.more_items ?? []
  const railItems = related.filter((item) => String(item.id) !== String(video?.id) && item.slug !== video?.slug)
  const railTitle = video?.ondemand_channel_context?.name
    ? `More from ${video.ondemand_channel_context.name}`
    : 'More Like This'
  const isPayPerViewLocked = video?.access === 'pay-per-view' && !video.is_purchased
  const isSubscriptionLocked = Boolean(video && video.access === 'paid' && !hasVideoAccess(video))
  const isLocked = isPayPerViewLocked || isSubscriptionLocked
  const playerUrl = video ? resolvePlayerUrl(video) : null
  const playerPoster = video ? resolvePreviewImage(video) : null
  const hasPlaylistPanel = Boolean(activePlaylist && playlistVideos.length > 0)
  const playerBackFallback = video?.ondemand_channel_context?.slug ? `/on-demand/${video.ondemand_channel_context.slug}` : '/videos'
  const playerStage = video ? (
    <div className="video-detail-player aspect-video h-auto min-h-0 w-full overflow-hidden bg-black sm:aspect-auto sm:h-[80svh] sm:min-h-[420px]">
      {isSubscriptionLocked ? (
        <PremiumPlayerLock video={video} />
      ) : isPayPerViewLocked ? (
        <div className="flex h-full w-full flex-col items-center justify-center gap-3 bg-black p-8 text-center">
          <Lock className="h-10 w-10 text-primary" />
          <h2 className="text-2xl font-bold">Purchase required</h2>
          <p className="max-w-md text-sm text-white/58">This video is protected by the existing pay-per-view access rules.</p>
        </div>
      ) : playerUrl && !isLocked ? (
        adsQuery.isLoading ? (
          <PlayerPreparing poster={playerPoster} />
        ) : (
          <VideoJsPlayer
            source={playerUrl}
            telemetry={video?.id ? { content_type: 'video', content_id: video.id, player_surface: 'watch', watched_channel_id: ondemandChannel } : undefined}
            poster={playerPoster}
            autoplay={autoplay}
            playTrigger={playTrigger}
            vastAds={ads.vast}
            customAds={ads.custom}
            onPlay={() => {
              if (playIdRef.current) return
              trackPlayMutation.mutate({ nextVideo: video, nextChannelId: channelId })
            }}
            onTimeUpdate={(seconds) => {
              if (playIdRef.current && seconds - lastWatchUpdateRef.current >= 15) {
                lastWatchUpdateRef.current = seconds
                updateWatchTimeMutation.mutate({ nextPlayId: playIdRef.current, seconds })
              }
            }}
            onPause={(seconds) => {
              if (!playIdRef.current || seconds <= lastWatchUpdateRef.current) return

              lastWatchUpdateRef.current = seconds
              updateWatchTimeMutation.mutate({ nextPlayId: playIdRef.current, seconds })
            }}
            onEnded={(seconds) => {
              if (playIdRef.current) {
                const finalSeconds = Math.max(seconds, lastWatchUpdateRef.current)
                lastWatchUpdateRef.current = finalSeconds
                updateWatchTimeMutation.mutate({ nextPlayId: playIdRef.current, seconds: finalSeconds })
              }

              if (nextPlaylistVideo?.slug && (effectivePlaylistId || channelId)) {
                window.location.href = buildPlaylistWatchUrl(nextPlaylistVideo, channelId, effectivePlaylistId)
              }
            }}
          />
        )
      ) : (
        <div className="flex h-full w-full items-center justify-center bg-black p-8 text-center text-white/56">
          No playable source was returned for this video.
        </div>
      )}
    </div>
  ) : null

  if (!slug) {
    return <PublicPage />
  }

  return (
    <main className="min-h-screen bg-[#050505] text-white">
      <AppHeader />

      {videoQuery.isLoading ? (
        <VideoDetailSkeleton />
      ) : videoQuery.isError || !video ? (
        <section className="px-4 py-16 sm:px-8 lg:px-12">
          <div className="rounded-md border border-white/10 bg-white/[0.04] p-8 text-white/68">
            {videoQuery.isError ? 'Video details could not be loaded.' : 'Video not found.'}
          </div>
        </section>
      ) : (
        <>
          {hasPlaylistPanel ? (
            <section className="bg-[#050505] px-3 pt-3 sm:px-6 lg:px-8 lg:pt-5">
              <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_520px] xl:items-start">
                <div className="overflow-hidden rounded-md bg-black ring-1 ring-white/10">
                  <PlayerHeader fallbackHref={playerBackFallback} />
                  {playerStage}
                </div>
                <PlaylistWatchPanel
                  playlist={activePlaylist}
                  videos={playlistVideos}
                  currentVideo={video}
                  currentIndex={currentPlaylistIndex}
                  channelId={channelId}
                  playlistId={effectivePlaylistId}
                  channelName={video.ondemand_channel_context?.name}
                />
              </div>
            </section>
          ) : (
            <section className="relative left-1/2 w-screen -translate-x-1/2 bg-black">
              <div className="w-screen">
                <PlayerHeader fallbackHref={playerBackFallback} />
                {playerStage}
              </div>
            </section>
          )}

          <section className="border-b border-white/10 bg-[#050505] px-3 py-5 sm:px-6 lg:px-8">
            <div className="w-full">
              <div className="flex flex-col gap-3 sm:gap-5 xl:flex-row xl:items-start xl:justify-between">
                <div className="min-w-0 flex-1">
                  <h1 className="line-clamp-2 text-xl font-black leading-snug text-white sm:text-2xl lg:text-[1.8rem]">
                    {cleanDisplayText(video.name, 'Video')}
                  </h1>
                  <div className="mt-3 flex flex-wrap items-center gap-x-6 gap-y-3.5">
                    <ChannelIdentity video={video} />
                    {/* sm+: rating sits beside the channel name. Phones show it under Share / Connect instead. */}
                    <div className="hidden sm:contents">
                      <ChannelRating
                        username={channelRatingUsername}
                        variant="inline"
                        className="sm:order-2 sm:border-l sm:border-white/10 sm:pl-6"
                      />
                    </div>
                    <div className="order-2 flex basis-full flex-wrap items-center gap-2 text-xs font-bold uppercase tracking-[0.12em] text-white/52 empty:hidden sm:order-3 sm:mt-1">
                      {!(isNativeIosApp() && video.access?.toLowerCase() === 'free') ? (
                        <Badge className="rounded-sm bg-primary text-black">{video.access ?? 'video'}</Badge>
                      ) : null}
                      {isSubscriptionLocked ? <Badge variant="outline" className="border-primary/50 bg-primary/10 text-primary">Premium</Badge> : null}
                      {video.is_restricted ? <Badge variant="outline" className="border-white/16 text-white/76">Age restricted</Badge> : null}
                      {channelId ? <Badge variant="outline" className="border-white/16 text-white/76">On Demand</Badge> : null}
                    </div>
                  </div>
                </div>

                <div className="flex shrink-0 flex-col gap-3 xl:items-end">
                  <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-white/58 sm:gap-x-5 sm:text-sm xl:justify-end">
                    <PlayerStats stats={contentStats} />
                    {video.release_date ? (
                      <span className="inline-flex items-center gap-2">
                        <Calendar className="h-4 w-4" />
                        {new Date(video.release_date).getFullYear()}
                      </span>
                    ) : null}
                    {video.duration ? (
                      <span className="inline-flex items-center gap-2">
                        <Clock className="h-4 w-4" />
                        {video.duration}
                      </span>
                    ) : null}
                    {video.imdb_rating ? (
                      <span className="inline-flex items-center gap-2">
                        <Star className="h-4 w-4" />
                        {video.imdb_rating}
                      </span>
                    ) : null}
                  </div>

                  <div className="relative z-[80] flex flex-wrap gap-2 xl:justify-end">
                  {isPayPerViewLocked ? (
                    <Button asChild className="bg-white text-black hover:bg-white/85">
                      <a href="/pay-per-view">
                        <Lock className="h-5 w-5" />
                        Rent / Buy
                      </a>
                    </Button>
                  ) : isSubscriptionLocked ? (
                    <PremiumActionButton video={video} />
                  ) : null}
                  <ShareMenu
                    title={cleanDisplayText(video.name, 'Video')}
                    embedCode={buildEmbedCode(video, ondemandChannel)}
                    playlistEmbedCode={effectivePlaylistId ? buildEmbedCode(video, ondemandChannel, effectivePlaylistId) : null}
                    copied={copiedShareUrl}
                    embedCopied={copiedEmbedCode}
                    playlistEmbedCopied={copiedPlaylistEmbedCode}
                    onCopy={() => {
                      copyText(currentShareUrl()).then(() => {
                        setCopiedShareUrl(true)
                        window.setTimeout(() => setCopiedShareUrl(false), 1800)
                      }).catch(() => undefined)
                    }}
                    onCopyEmbed={() => {
                      copyText(buildEmbedCode(video, ondemandChannel)).then(() => {
                        setCopiedEmbedCode(true)
                        window.setTimeout(() => setCopiedEmbedCode(false), 1800)
                      }).catch(() => undefined)
                    }}
                    onCopyPlaylistEmbed={() => {
                      if (!effectivePlaylistId) return

                      copyText(buildEmbedCode(video, ondemandChannel, effectivePlaylistId)).then(() => {
                        setCopiedPlaylistEmbedCode(true)
                        window.setTimeout(() => setCopiedPlaylistEmbedCode(false), 1800)
                      }).catch(() => undefined)
                    }}
                  />
                  <Button asChild size="lg" variant="secondary" className="bg-white/14 text-white hover:bg-white/24 max-sm:flex-1">
                    <a href="https://ezwayconnect.com" target="_blank" rel="noreferrer">
                      <UsersRound className="h-5 w-5" />
                      Connect
                    </a>
                  </Button>
                  </div>

                  <div className="empty:hidden sm:hidden">
                    <ChannelRating username={channelRatingUsername} variant="inline" />
                  </div>
                </div>
              </div>

              {isSubscriptionLocked ? <PremiumAccessNotice video={video} /> : null}

              {(video.description || video.short_desc) ? (
                <div className="mt-5 rounded-md bg-white/[0.045] p-4 text-sm leading-7 text-white/72 ring-1 ring-white/8">
                  {stripHtml(video.description ?? video.short_desc ?? '')}
                </div>
              ) : null}
            </div>
          </section>

          <AdStrip ads={ads.custom.filter((ad) => String(ad.placement ?? '').toLowerCase() !== 'player')} />

          {railItems.length > 0 ? (
            <section className="px-3 pb-16 sm:px-6 lg:px-8">
              <h2 className="mb-4 text-2xl font-bold">{railTitle}</h2>
              <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-6">
                {railItems.map((item) => (
                  <RelatedCard key={item.id} item={item} channelId={channelId} />
                ))}
              </div>
            </section>
          ) : null}
          <AdBannerSlider placement="video" />
        </>
      )}
    </main>
  )
}

function postToEmbedHost(message: Record<string, unknown>) {
  if (window.parent === window) return
  window.parent.postMessage({ source: 'ezway-tv-embed', ...message }, '*')
}

/**
 * Talks with the page that embeds this player (eZWay Connect): reports picture-in-picture, so "Back to tab"
 * can bring the member back to the video's page, reports when the video starts playing (Connect counts plays
 * in its own analytics), and pauses when that page is hidden.
 * Nothing private is sent: only what the player is doing.
 */
function useEmbedHostMessages() {
  useEffect(() => {
    if (window.parent === window) return undefined
    const playerVideo = () => document.querySelector('video')
    const onEnter = () => postToEmbedHost({ type: 'pip', active: true })
    const onPlay = (event: Event) => {
      if (event.target instanceof HTMLVideoElement) postToEmbedHost({ type: 'play' })
    }
    // "Back to tab" leaves picture-in-picture still playing; closing the small window pauses the video.
    const onLeave = () => window.setTimeout(() => {
      const video = playerVideo()
      postToEmbedHost({ type: 'pip', active: false, playing: Boolean(video && !video.paused) })
    }, 250)
    const onMessage = (event: MessageEvent) => {
      if (event.source !== window.parent || event.data?.source !== 'ezway-connect') return
      if (event.data.type === 'pause' && !document.pictureInPictureElement) playerVideo()?.pause()
    }
    document.addEventListener('enterpictureinpicture', onEnter, true)
    document.addEventListener('leavepictureinpicture', onLeave, true)
    document.addEventListener('play', onPlay, true)
    window.addEventListener('message', onMessage)
    return () => {
      document.removeEventListener('enterpictureinpicture', onEnter, true)
      document.removeEventListener('leavepictureinpicture', onLeave, true)
      document.removeEventListener('play', onPlay, true)
      window.removeEventListener('message', onMessage)
    }
  }, [])
}

export function VideoEmbedPage() {
  const slug = getEmbedSlugFromPath()
  const ondemandChannel = getQueryValue('ondemand_channel')
  const playlistId = getQueryValue('playlist')
  const autoplay = getQueryValue('autoplay') === '1'
  const muted = autoplay || getQueryValue('muted') === '1'
  const isHeroPromo = getQueryValue('hero') === '1'
  // Embedded in eZWay Connect: Connect moves between its own video pages, so the player tells it what happens.
  const inConnect = getQueryValue('parent') === 'connect'
  const [isPlaying, setIsPlaying] = useState(false)
  useEmbedHostMessages()
  const embedViewRef = useRef<string | null>(null)
  const embedPlayRef = useRef<string | null>(null)
  const videoQuery = useQuery({
    queryKey: ['video-embed', slug, ondemandChannel],
    queryFn: () => loadEmbeddedVideoDetail(slug, ondemandChannel),
    enabled: Boolean(slug),
  })
  const video = videoQuery.data as VideoDetail | null | undefined
  const videoId = video?.id
  const channelId = video?.ondemand_channel_context?.id ?? ondemandChannel
  const channelUsername = video?.ondemand_channel_context?.username ?? video?.author_channels?.[0]?.username
  const effectivePlaylistId = playlistId
  const playlistQuery = useQuery({
    queryKey: ['video-embed-playlist', channelUsername, effectivePlaylistId],
    queryFn: () => loadOnDemandProfile(channelUsername as string),
    enabled: Boolean(channelUsername && effectivePlaylistId),
    staleTime: 60_000,
  })
  const activePlaylist = useMemo(() => {
    if (!effectivePlaylistId) return null

    return (playlistQuery.data?.playlists ?? [])
      .find((item) => String(item.id) === String(effectivePlaylistId)) ?? null
  }, [effectivePlaylistId, playlistQuery.data?.playlists])
  const playlistVideos = activePlaylist?.videos ?? []
  const currentPlaylistIndex = playlistVideos.findIndex((item) => String(item.id) === String(video?.id) || item.slug === video?.slug)
  const nextPlaylistVideo = currentPlaylistIndex >= 0 ? playlistVideos[currentPlaylistIndex + 1] ?? null : null
  const adsQuery = useQuery({
    queryKey: ['video-embed-ads', videoId],
    queryFn: () => loadVideoAds(videoId as string | number),
    enabled: Boolean(videoId && !isHeroPromo),
    staleTime: 30_000,
  })
  const playerUrl = video ? resolvePlayerUrl(video) : null
  const playerPoster = video ? resolvePreviewImage(video) : null
  const isPayPerViewLocked = video?.access === 'pay-per-view' && !video.is_purchased
  const isSubscriptionLocked = Boolean(video && video.access === 'paid' && !hasVideoAccess(video))
  const embedTrackingKey = videoId ? String(videoId) + ':' + (ondemandChannel ?? '') : null

  useEffect(() => {
    if (!video || !embedTrackingKey || embedViewRef.current === embedTrackingKey) return

    embedViewRef.current = embedTrackingKey
    trackVideoView(video, channelId, { surface: 'embed', watchedChannelId: ondemandChannel }).catch(() => undefined)
  }, [channelId, embedTrackingKey, ondemandChannel, video])

  return (
    <main className="h-screen w-screen overflow-hidden bg-black text-white">
      <div className={[
        'mx-auto h-full w-full overflow-hidden bg-black',
        activePlaylist && playlistVideos.length > 0 ? 'flex flex-col md:grid md:grid-cols-[minmax(0,1fr)_340px] xl:grid-cols-[minmax(0,1fr)_420px]' : 'relative aspect-video max-h-screen max-w-[calc(100vh*16/9)]',
      ].join(' ')}>
        <div className={[
          'relative min-h-0 min-w-0 overflow-hidden bg-black',
          activePlaylist && playlistVideos.length > 0 ? 'aspect-video h-auto w-full shrink-0 md:aspect-auto md:h-full' : 'h-full',
        ].join(' ')}>
        {videoQuery.isLoading ? (
          <PlayerPreparing />
        ) : videoQuery.isError || !video ? (
          <EmbedState message={videoQuery.isError ? 'Video could not be loaded.' : 'Video not found.'} />
        ) : isSubscriptionLocked ? (
          <PremiumPlayerLock video={video} />
        ) : isPayPerViewLocked ? (
          <EmbedState icon={<Lock className="h-8 w-8 text-primary" />} title="Purchase required" message="Open eZWay TV to unlock this video." />
        ) : playerUrl ? (
          adsQuery.isLoading && !isHeroPromo ? (
            <PlayerPreparing poster={playerPoster} />
          ) : (
            <VideoJsPlayer
              source={playerUrl}
              telemetry={video?.id ? { content_type: 'video', content_id: video.id, player_surface: 'embed', watched_channel_id: ondemandChannel } : undefined}
              poster={playerPoster}
              autoplay={autoplay}
              muted={muted}
              pausedOverlay={<EmbedPausedIdentity video={video} />}
              vastAds={isHeroPromo ? [] : (adsQuery.data?.vast ?? [])}
              onPlay={() => {
                setIsPlaying(true)
                if (!embedTrackingKey || embedPlayRef.current === embedTrackingKey) return

                embedPlayRef.current = embedTrackingKey
                trackVideoPlay(video, channelId, { surface: 'embed', watchedChannelId: ondemandChannel }).catch(() => undefined)
              }}
              onPause={() => setIsPlaying(false)}
              onEnded={() => {
                setIsPlaying(false)
                if (inConnect) {
                  postToEmbedHost({ type: 'ended' })
                  return
                }
                if (nextPlaylistVideo?.slug && effectivePlaylistId) {
                  window.location.href = buildPlaylistEmbedUrl(nextPlaylistVideo, channelId, effectivePlaylistId, true)
                }
              }}
            />
          )
        ) : (
          <EmbedState message="No playable source was returned for this video." />
        )}
        {video ? <EmbedBrandBadge compact={isPlaying} video={video} ondemandChannel={ondemandChannel} /> : null}
        </div>
        {video && activePlaylist && playlistVideos.length > 0 ? (
          <EmbedPlaylistPanel
            playlist={activePlaylist}
            videos={playlistVideos}
            currentVideo={video}
            currentIndex={currentPlaylistIndex}
            channelId={channelId}
            playlistId={effectivePlaylistId}
            channelName={video.ondemand_channel_context?.name ?? video.author_channels?.[0]?.name}
          />
        ) : null}
      </div>
    </main>
  )
}

function EmbedPlaylistPanel({
  playlist,
  videos,
  currentVideo,
  currentIndex,
  channelId,
  playlistId,
  channelName,
}: {
  playlist: NonNullable<MediaItem['playlists']>[number]
  videos: MediaItem[]
  currentVideo: MediaItem
  currentIndex: number
  channelId?: string | number | null
  playlistId: string
  channelName?: string | null
}) {
  return (
    <aside className="flex min-h-0 flex-1 flex-col overflow-hidden border-t border-white/12 bg-[#151515] md:border-l md:border-t-0">
      <div className="border-b border-white/10 bg-white/[0.045] px-4 py-3">
        <div className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h1 className="line-clamp-2 text-base font-black leading-tight text-white">{cleanDisplayText(playlist.name, 'Playlist')}</h1>
            <p className="mt-1 truncate text-xs font-semibold text-white/52">
              {[channelName, `${Math.max(0, currentIndex) + 1} / ${videos.length}`].filter(Boolean).join(' · ')}
            </p>
          </div>
          <span className="inline-flex shrink-0 items-center gap-1.5 rounded-sm bg-black/55 px-2 py-1 text-xs font-black text-white">
            <ListVideo className="h-3.5 w-3.5" />
            {videos.length}
          </span>
        </div>
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto [scrollbar-width:thin]">
        {videos.map((item, index) => {
          const active = String(item.id) === String(currentVideo.id) || item.slug === currentVideo.slug
          const image = resolvePreviewImage(item)

          return (
            <a
              key={`${playlist.id}-${item.id}`}
              href={buildPlaylistEmbedUrl(item, channelId, playlistId, true)}
              className={[
                'grid grid-cols-[22px_108px_minmax(0,1fr)] gap-2.5 border-b border-white/8 px-3 py-2.5 transition last:border-b-0',
                active ? 'bg-primary/14 text-white' : 'text-white/82 hover:bg-white/[0.06] hover:text-white',
              ].join(' ')}
            >
              <span className="flex items-center justify-center text-xs font-bold text-white/58">
                {active ? <Play className="h-3.5 w-3.5 fill-primary text-primary" /> : index + 1}
              </span>
              <span className="relative aspect-video overflow-hidden rounded-sm bg-black">
                {image ? <img src={image} alt="" className="h-full w-full object-cover" loading="lazy" /> : null}
                {item.duration ? <span className="absolute bottom-1 right-1 bg-black/78 px-1 py-0.5 text-[9px] font-black text-white">{item.duration}</span> : null}
              </span>
              <span className="min-w-0 py-0.5">
                <span className="line-clamp-2 text-xs font-black leading-snug">{cleanDisplayText(item.name, 'Video')}</span>
                {channelName ? <span className="mt-1 block truncate text-[11px] font-semibold text-white/46">{channelName}</span> : null}
              </span>
            </a>
          )
        })}
      </div>
    </aside>
  )
}

function EmbedPausedIdentity({ video }: { video: VideoDetail }) {
  const channel = video.author_channels?.[0]
  const title = cleanDisplayText(video.name, 'Video')
  const author = cleanDisplayText(
    channel?.name ?? video.ondemand_channel_context?.name ?? video.channel_name,
    'eZWay TV',
  )
  const image = channel?.avatar_image_url ?? channel?.avatar ?? video.avatar_image_url ?? video.profile_image ?? null

  return (
    <div className="pointer-events-none absolute inset-x-0 top-0 z-40 bg-gradient-to-b from-black/88 via-black/56 to-transparent px-4 pb-14 pt-4 sm:px-6 sm:pb-20 sm:pt-5">
      <div className="flex min-w-0 max-w-[82%] items-center gap-3">
        <span className="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full border border-white/20 bg-black/60 text-xs font-black text-white sm:h-11 sm:w-11">
          {image ? <img src={image} alt="" className="h-full w-full object-cover" /> : initials(author)}
        </span>
        <span className="min-w-0 drop-shadow-[0_2px_8px_rgba(0,0,0,0.95)]">
          <span className="block truncate text-sm font-black leading-tight text-white sm:text-lg">{title}</span>
          <span className="mt-1 block truncate text-xs font-semibold text-white/78 sm:text-sm">{author}</span>
        </span>
      </div>
    </div>
  )
}

function EmbedBrandBadge({ compact, video, ondemandChannel }: { compact: boolean; video: VideoDetail; ondemandChannel?: string | null }) {
  const { appName, logo } = useBranding()
  const displayName = appName || 'eZWay TV'
  const displayLogo = logo ?? 'https://ezwayott.sfo3.digitaloceanspaces.com/logos/image/ezwaytv_white_6a26f75c71a3d.png'
  const watchUrl = buildWatchUrl(video, ondemandChannel)
  const [imageFailed, setImageFailed] = useState(false)

  useEffect(() => {
    setImageFailed(false)
  }, [displayLogo])

  return (
    <a
      href={watchUrl}
      target="_blank"
      rel="noreferrer"
      aria-label={`Watch on ${displayName}`}
      title={`Watch on ${displayName}`}
      className={[
        'absolute bottom-16 right-4 z-50 inline-flex h-10 items-center gap-2 rounded-md border border-white/14 bg-black/62 shadow-xl shadow-black/40 backdrop-blur-md transition hover:bg-black/82 sm:right-5',
        compact ? 'max-w-[38%] px-2.5' : 'max-w-[58%] px-3',
      ].join(' ')}
    >
      {!compact ? <span className="shrink-0 text-xs font-black text-white sm:text-sm">Watch on</span> : null}
      {displayLogo && !imageFailed ? (
        <img
          src={displayLogo}
          alt={displayName}
          className={[
            'w-auto object-contain',
            compact ? 'max-h-5 max-w-[92px] sm:max-h-6 sm:max-w-[112px]' : 'max-h-5 max-w-[110px] sm:max-h-6 sm:max-w-[140px]',
          ].join(' ')}
          loading="lazy"
          decoding="async"
          onError={() => setImageFailed(true)}
        />
      ) : (
        <span className="truncate text-xs font-black text-white sm:text-sm">{displayName}</span>
      )}
    </a>
  )
}

function EmbedState({ icon, title = 'Video unavailable', message }: { icon?: ReactNode; title?: string; message: string }) {
  return (
    <div className="flex h-full w-full flex-col items-center justify-center gap-3 bg-black p-8 text-center">
      {icon}
      <h1 className="text-xl font-black">{title}</h1>
      <p className="max-w-md text-sm leading-6 text-white/58">{message}</p>
    </div>
  )
}

function PlayerPreparing({ poster }: { poster?: string | null }) {
  return (
    <div className="relative flex h-full min-h-0 w-full items-center justify-center overflow-hidden bg-black sm:min-h-[320px]">
      {poster ? <img src={poster} alt="" className="absolute inset-0 h-full w-full object-cover opacity-35" /> : null}
      <div className="absolute inset-0 bg-black/58" />
      <div className="relative flex items-center gap-3 text-sm font-semibold text-white/72">
        <span className="h-6 w-6 animate-spin rounded-full border-2 border-white/20 border-t-primary" />
        Preparing player
      </div>
    </div>
  )
}

function PlayerStats({ stats }: { stats?: ContentStats | null }) {
  if (!stats?.show_views_frontend) return null

  const views = Number(stats.display_views ?? stats.total_views ?? 0)

  return (
    <span className="inline-flex items-center gap-2">
      <Eye className="h-4 w-4" />
      {formatCompactCount(views)} views
    </span>
  )
}

function PremiumAccessNotice({ video }: { video: VideoDetail }) {
  return (
    <div className="mt-6 max-w-3xl rounded-md border border-primary/26 bg-primary/10 p-4 text-sm text-white/76">
      <div className="flex items-start gap-3">
        <span className="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-primary text-black">
          <Lock className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-base font-black text-white">Premium plan required</h2>
          <p className="mt-1 leading-6">
            This video is included with {requiredPlanLabel(video)}. Upgrade your plan to unlock playback.
          </p>
          <div className="mt-3 flex flex-wrap gap-2 text-xs font-semibold text-white/58">
            <span className="inline-flex items-center gap-1.5 rounded-full border border-white/10 bg-black/30 px-3 py-1">
              <Check className="h-3.5 w-3.5 text-primary" />
              Premium video access
            </span>
            <span className="inline-flex items-center gap-1.5 rounded-full border border-white/10 bg-black/30 px-3 py-1">
              <Check className="h-3.5 w-3.5 text-primary" />
              Watch on supported devices
            </span>
          </div>
        </div>
      </div>
    </div>
  )
}

function PremiumActionButton({ video }: { video: VideoDetail }) {
  if (isNativeIosApp()) return null

  if (!isAuthenticated()) {
    return (
      <Button asChild size="lg" className="bg-white text-black hover:bg-white/85">
        <a href={`/login?redirect=${encodeURIComponent(window.location.href)}`}>
          <Lock className="h-5 w-5" />
          Sign In to Watch
        </a>
      </Button>
    )
  }

  return (
    <Button asChild size="lg" className="bg-white text-black hover:bg-white/85">
      <a href="/subscription-plan">
        <Lock className="h-5 w-5" />
        Upgrade Plan
      </a>
    </Button>
  )
}

function PlayerHeader({ fallbackHref }: { fallbackHref: string }) {
  return (
    <div className="flex min-h-12 items-center border-b border-white/10 bg-[#050505] px-3 py-2 sm:min-h-14 sm:px-5">
      <PlayerBackButton fallbackHref={fallbackHref} />
    </div>
  )
}

function PremiumPlayerLock({ video }: { video: VideoDetail }) {
  const poster = resolvePreviewImage(video)

  return (
    <div className="relative flex h-full min-h-0 w-full flex-col items-center justify-center overflow-hidden bg-black p-8 text-center sm:min-h-[320px]">
      {poster ? (
        <img src={poster} alt="" className="absolute inset-0 h-full w-full object-cover opacity-28" />
      ) : null}
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(212,168,67,0.18),transparent_36%),linear-gradient(180deg,rgba(0,0,0,0.50),#000_100%)]" />
      <div className="relative flex max-w-md flex-col items-center">
        <span className="flex h-14 w-14 items-center justify-center rounded-full border border-primary/40 bg-primary/14 text-primary shadow-2xl shadow-primary/15">
          <Lock className="h-7 w-7" />
        </span>
        <h2 className="mt-5 text-2xl font-black">Premium Content</h2>
        <p className="mt-3 text-sm leading-6 text-white/62">
          {isAuthenticated()
            ? `${requiredPlanLabel(video)} is required to play this video.`
            : 'Sign in or choose a subscription plan to play this video.'}
        </p>
        <div className="mt-6">
          <PremiumActionButton video={video} />
        </div>
      </div>
    </div>
  )
}

function ChannelIdentity({ video }: { video: VideoDetail }) {
  const channel = video.author_channels?.[0]
  const name = cleanDisplayText(channel?.name ?? video.ondemand_channel_context?.name, 'eZWay TV')
  const username = channel?.username ?? video.ondemand_channel_context?.username
  const image = channel?.avatar_image_url ?? channel?.avatar ?? video.avatar_image_url ?? video.profile_image ?? null
  const href = username ? `/on-demand/${username}` : video.ondemand_channel_context?.url ?? '/on-demand'

  return (
    <a href={href} className="group flex min-w-0 items-center gap-3 text-left">
      <span className="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white/10 text-sm font-black text-white/64 ring-1 ring-white/12">
        {image ? <img src={image} alt="" className="h-full w-full object-cover" loading="lazy" decoding="async" /> : initials(name)}
      </span>
      <span className="min-w-0">
        <span className="block truncate text-base font-black text-white group-hover:text-white/84">{name}</span>
        <span className="mt-0.5 inline-flex items-center gap-1.5 text-xs font-semibold text-white/46">
          <Tv className="h-3.5 w-3.5" />
          On Demand Channel
        </span>
      </span>
    </a>
  )
}
function ChannelBadges({ channels }: { channels: AuthorChannel[] }) {
  if (channels.length === 0) return null

  return (
    <div className="mt-5 flex flex-wrap gap-3">
      {channels.map((channel) => (
        <ChannelBadge key={`${channel.id}-${channel.username}`} channel={channel} />
      ))}
    </div>
  )
}

function ChannelBadge({ channel }: { channel: AuthorChannel }) {
  const image = channel.avatar_image_url ?? channel.avatar ?? null
  const name = cleanDisplayText(channel.name, 'On Demand Channel')

  return (
    <a
      href={channel.username ? `/on-demand/${channel.username}` : '/on-demand'}
      className="group inline-flex min-h-14 max-w-full items-center gap-3 rounded-md border border-white/12 bg-white/[0.055] px-3 py-2 text-left shadow-lg shadow-black/20 transition hover:border-primary/55 hover:bg-white/[0.095]"
    >
      <span className="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border border-primary/45 bg-primary/14 text-sm font-black text-primary ring-2 ring-black/35">
        {image ? <img src={image} alt="" className="h-full w-full object-cover" loading="lazy" /> : initials(name)}
      </span>
      <span className="min-w-0">
        <span className="flex items-center gap-1.5 text-[10px] font-black uppercase tracking-[0.12em] text-primary/88">
          <Tv className="h-3.5 w-3.5" />
          On Demand
        </span>
        <span className="mt-0.5 block max-w-[240px] truncate text-sm font-black text-white group-hover:text-white">
          {name}
        </span>
      </span>
    </a>
  )
}

const PLAYLIST_COLLAPSED_KEY = 'ezway:playlist-collapsed'

function PlaylistWatchPanel({
  playlist,
  videos,
  currentVideo,
  currentIndex,
  channelId,
  playlistId,
  channelName,
}: {
  playlist: NonNullable<MediaItem['playlists']>[number]
  videos: MediaItem[]
  currentVideo: MediaItem
  currentIndex: number
  channelId?: string | number | null
  playlistId?: string | null
  channelName?: string | null
}) {
  const safeIndex = currentIndex >= 0 ? currentIndex : 0
  const listRef = useRef<HTMLDivElement | null>(null)
  // Below xl the panel is stacked under the player, so let viewers fold it away.
  // The choice is remembered across videos.
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return window.localStorage.getItem(PLAYLIST_COLLAPSED_KEY) === '1'
    } catch {
      return false
    }
  })
  const nextVideo = videos.length > 1 ? videos[(safeIndex + 1) % videos.length] : null

  function toggleCollapsed() {
    setCollapsed((value) => {
      const next = !value
      try {
        window.localStorage.setItem(PLAYLIST_COLLAPSED_KEY, next ? '1' : '0')
      } catch {
        // storage unavailable (private mode) — keep in-memory state only
      }
      return next
    })
  }

  // Scroll the list itself (not the page) so the playing video is visible.
  useEffect(() => {
    const list = listRef.current
    const active = list?.querySelector<HTMLElement>('[data-active="true"]')
    if (!list || !active) return
    list.scrollTop = Math.max(0, active.offsetTop - active.offsetHeight)
  }, [currentVideo.id, videos.length, collapsed])

  return (
    <aside
      className={[
        'flex flex-col overflow-hidden rounded-md border border-white/12 bg-[#151515] shadow-2xl shadow-black/35 xl:max-h-[80svh]',
        collapsed ? 'xl:h-[80svh] xl:min-h-[420px]' : 'sm:h-[80svh] sm:min-h-[420px]',
      ].join(' ')}
    >
      <div className="border-b border-white/10 bg-white/[0.045] px-4 py-3">
        <div className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="line-clamp-2 text-lg font-black leading-tight text-white">{cleanDisplayText(playlist.name, 'Playlist')}</h2>
            <p className="mt-1 text-xs font-semibold text-white/52">
              {[channelName, `${safeIndex + 1} / ${videos.length}`].filter(Boolean).join(' · ')}
            </p>
          </div>
          <button
            type="button"
            onClick={toggleCollapsed}
            aria-expanded={!collapsed}
            aria-controls="playlist-watch-list"
            aria-label={collapsed ? 'Expand playlist' : 'Collapse playlist'}
            title={collapsed ? 'Expand playlist' : 'Collapse playlist'}
            className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-sm border border-white/12 bg-black/55 px-2.5 text-xs font-black text-white transition hover:border-primary/55 hover:bg-primary/14 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary xl:pointer-events-none xl:h-auto xl:border-transparent xl:py-0.5"
          >
            <ListVideo className="h-3.5 w-3.5" />
            {videos.length}
            <ChevronDown className={['h-4 w-4 transition-transform xl:hidden', collapsed ? '' : 'rotate-180'].join(' ')} />
          </button>
        </div>
      </div>

      {collapsed && nextVideo ? (
        <a
          href={buildPlaylistWatchUrl(nextVideo, channelId, playlistId)}
          className="flex items-center gap-2 px-4 py-2.5 text-xs text-white/62 transition hover:bg-white/[0.06] hover:text-white xl:hidden"
        >
          <Play className="h-3.5 w-3.5 shrink-0 fill-primary text-primary" />
          <span className="shrink-0 font-bold uppercase tracking-wide text-white/46">Up next</span>
          <span className="min-w-0 truncate font-semibold">{cleanDisplayText(nextVideo.name, 'Video')}</span>
        </a>
      ) : null}

      {/* Mobile: cap at ~10 rows (84px each) and scroll; sm+ uses the panel's fixed height. */}
      <div
        ref={listRef}
        id="playlist-watch-list"
        className={[
          'relative max-h-[840px] min-h-0 flex-1 overflow-y-auto overscroll-contain [scrollbar-width:thin] sm:max-h-none',
          collapsed ? 'hidden xl:block' : '',
        ].join(' ')}
      >
        {videos.map((item, index) => {
          const active = String(item.id) === String(currentVideo.id) || item.slug === currentVideo.slug
          const image = item.poster_image ?? item.poster_tv_image ?? item.thumbnail_url ?? item.cover_image_url ?? item.details?.thumbnail_image
          const href = buildPlaylistWatchUrl(item, channelId, playlistId)

          return (
            <a
              key={`${playlist.id}-${item.id}`}
              href={href}
              data-active={active ? 'true' : undefined}
              className={[
                'grid grid-cols-[22px_112px_minmax(0,1fr)] gap-2.5 border-b border-white/8 px-3 py-2.5 transition last:border-b-0 sm:grid-cols-[26px_132px_minmax(0,1fr)]',
                active ? 'bg-primary/14 text-white' : 'text-white/82 hover:bg-white/[0.06] hover:text-white',
              ].join(' ')}
            >
              <span className="flex items-center justify-center text-xs font-bold text-white/58">
                {active ? <Play className="h-3.5 w-3.5 fill-primary text-primary" /> : index + 1}
              </span>
              <span className="relative block overflow-hidden rounded bg-black">
                <MediaThumbnail
                  src={image}
                  alt={cleanDisplayText(item.name)}
                  previewSrc={active ? null : previewHref(item)}
                  className="aspect-video"
                  imageClassName="object-cover"
                />
                {item.duration ? <span className="absolute bottom-1 right-1 rounded-sm bg-black/78 px-1.5 py-0.5 text-[10px] font-black text-white">{item.duration}</span> : null}
              </span>
              <span className="min-w-0 py-0.5">
                <span className="line-clamp-2 text-sm font-black leading-snug">{cleanDisplayText(item.name, 'Video')}</span>
                {channelName ? <span className="mt-1 block truncate text-xs font-semibold text-white/46">{channelName}</span> : null}
              </span>
            </a>
          )
        })}
      </div>
    </aside>
  )
}

function RelatedCard({ item, channelId, playlistId }: { item: MediaItem; channelId?: string | number | null; playlistId?: string | null }) {
  const href = playlistId ? buildPlaylistWatchUrl(item, channelId, playlistId) : buildVideoHref(item, channelId)
  const image = item.poster_image ?? item.poster_tv_image ?? item.thumbnail_url ?? item.cover_image_url ?? item.details?.thumbnail_image

  return (
    <a href={href} className="group block min-w-0">
      <div className="relative overflow-hidden rounded-md border border-white/10 bg-black transition group-hover:scale-[1.025] group-hover:border-primary/60">
        <MediaThumbnail
          src={image}
          alt={cleanDisplayText(item.name)}
          previewSrc={previewHref(item)}
          className="aspect-video"
          imageClassName="object-cover"
        />
        <div className="absolute inset-0 bg-gradient-to-t from-black/88 via-black/10 to-transparent" />
        <div className="absolute left-3 top-3 flex h-10 w-10 items-center justify-center rounded-full bg-white/20 backdrop-blur">
          <Play className="h-5 w-5 fill-white text-white" />
        </div>
        {item.duration ? <Badge className="absolute bottom-3 right-3 rounded-sm bg-black/70 text-white">{item.duration}</Badge> : null}
      </div>
      <h3 className="mt-2 line-clamp-2 text-sm font-bold leading-snug">{cleanDisplayText(item.name, 'Video')}</h3>
    </a>
  )
}

function initials(value: string) {
  const letters = value
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('')

  return letters || 'OD'
}

function AdStrip({ ads, label = 'Custom ads available' }: { ads: VideoAd[]; label?: string }) {
  if (ads.length === 0) return null

  return (
    <section className="px-3 pb-8 sm:px-6 lg:px-8">
      <div className="mb-3 text-sm font-bold uppercase text-primary">{label}</div>
      <div className="grid gap-3 md:grid-cols-3">
        {ads.slice(0, 3).map((ad, index) => (
          <a
            key={`${ad.id ?? index}`}
            href={ad.redirect_url ?? ad.url ?? ad.vast_url ?? '#'}
            className="rounded-md border border-white/10 bg-white/[0.045] p-4 text-sm font-semibold text-white/78 hover:bg-white/[0.08]"
          >
            {cleanDisplayText(ad.title ?? ad.name, `Ad ${index + 1}`)}
          </a>
        ))}
      </div>
    </section>
  )
}

function ShareMenu({
  title,
  embedCode,
  playlistEmbedCode,
  copied,
  embedCopied,
  playlistEmbedCopied,
  onCopy,
  onCopyEmbed,
  onCopyPlaylistEmbed,
}: {
  title: string
  embedCode: string
  playlistEmbedCode?: string | null
  copied: boolean
  embedCopied: boolean
  playlistEmbedCopied: boolean
  onCopy: () => void
  onCopyEmbed: () => void
  onCopyPlaylistEmbed: () => void
}) {
  const [open, setOpen] = useState(false)
  const [embedMode, setEmbedMode] = useState<'video' | 'playlist'>('video')
  const menuRef = useRef<HTMLDivElement | null>(null)
  const selectedEmbedCode = embedMode === 'playlist' && playlistEmbedCode ? playlistEmbedCode : embedCode
  const selectedEmbedCopied = embedMode === 'playlist' ? playlistEmbedCopied : embedCopied
  const shareUrl = currentShareUrl()
  const shareText = `Watch ${title} on EZWay TV`
  const shareTargets = [
    {
      label: 'LinkedIn',
      icon: LinkedInIcon,
      tone: 'hover:border-[#0a66c2]/70 hover:bg-[#0a66c2]/18',
      href: `https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(shareUrl)}`,
    },
    {
      label: 'Facebook',
      icon: FacebookIcon,
      tone: 'hover:border-[#1877f2]/70 hover:bg-[#1877f2]/18',
      href: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl)}`,
    },
    {
      label: 'X',
      icon: XIcon,
      tone: 'hover:border-white/50 hover:bg-white/14',
      href: `https://twitter.com/intent/tweet?url=${encodeURIComponent(shareUrl)}&text=${encodeURIComponent(shareText)}`,
    },
    {
      label: 'WhatsApp',
      icon: WhatsAppIcon,
      tone: 'hover:border-[#25d366]/70 hover:bg-[#25d366]/18',
      href: `https://wa.me/?text=${encodeURIComponent(`${shareText} ${shareUrl}`)}`,
    },
    {
      label: 'SMS',
      icon: MessageCircle,
      tone: 'hover:border-primary/70 hover:bg-primary/16',
      href: `sms:?&body=${encodeURIComponent(`${shareText} ${shareUrl}`)}`,
    },
  ]

  useEffect(() => {
    if (!open) return

    const onPointerDown = (event: PointerEvent) => {
      if (!menuRef.current?.contains(event.target as Node)) {
        setOpen(false)
      }
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false)
    }

    document.addEventListener('pointerdown', onPointerDown)
    document.addEventListener('keydown', onKeyDown)

    return () => {
      document.removeEventListener('pointerdown', onPointerDown)
      document.removeEventListener('keydown', onKeyDown)
    }
  }, [open])

  return (
    <div ref={menuRef} className="relative z-[90] max-sm:contents">
      <Button
        type="button"
        size="lg"
        variant="secondary"
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
        className="bg-white/14 text-white hover:bg-white/24 max-sm:flex-1"
      >
        <Share2 className="h-5 w-5" />
        Share
      </Button>
      <div
        role="menu"
        className={[
          'absolute right-0 top-full z-[120] mt-3 w-[min(24rem,calc(100vw-2rem))] rounded-md border border-white/12 bg-[#111]/98 p-3 shadow-2xl shadow-black/50 backdrop-blur transition',
          open ? 'visible opacity-100' : 'pointer-events-none invisible opacity-0',
          'max-sm:static max-sm:order-last max-sm:mt-0 max-sm:w-full max-sm:basis-full max-sm:shadow-none',
          open ? 'max-sm:block' : 'max-sm:hidden',
        ].join(' ')}
      >
        <div className="grid grid-cols-6 gap-2">
          {shareTargets.map(({ label, icon: Icon, href, tone }) => (
            <a
              key={label}
              href={href}
              target={href.startsWith('http') ? '_blank' : undefined}
              rel={href.startsWith('http') ? 'noreferrer' : undefined}
              role="menuitem"
              onClick={() => setOpen(false)}
              aria-label={`Share on ${label}`}
              title={label}
              className={[
                'inline-flex h-11 w-11 items-center justify-center rounded-md border border-white/10 bg-white/[0.07] text-white/86 transition hover:text-white',
                tone,
              ].join(' ')}
            >
              <Icon className="h-[18px] w-[18px] shrink-0" />
              <span className="sr-only">{label}</span>
            </a>
          ))}
          <button
            type="button"
            role="menuitem"
            onClick={() => {
              onCopy()
              setOpen(false)
            }}
            aria-label={copied ? 'Link copied' : 'Copy link'}
            title={copied ? 'Copied' : 'Copy link'}
            className="inline-flex h-11 w-11 items-center justify-center rounded-md border border-white/10 bg-white/[0.07] text-white/86 transition hover:border-primary/70 hover:bg-primary/16 hover:text-white"
          >
            {copied ? <Check className="h-[18px] w-[18px] shrink-0" /> : <Copy className="h-[18px] w-[18px] shrink-0" />}
            <span className="sr-only">{copied ? 'Copied' : 'Copy Link'}</span>
          </button>
        </div>
        <div className="mt-3 rounded-md border border-white/10 bg-black/38 p-3">
          {playlistEmbedCode ? (
            <div className="mb-3 grid grid-cols-2 rounded-md bg-white/[0.06] p-1" role="group" aria-label="Embed type">
              <button
                type="button"
                onClick={() => setEmbedMode('video')}
                className={[
                  'rounded-sm px-3 py-2 text-xs font-black transition',
                  embedMode === 'video' ? 'bg-white text-black' : 'text-white/64 hover:text-white',
                ].join(' ')}
              >
                Video only
              </button>
              <button
                type="button"
                onClick={() => setEmbedMode('playlist')}
                className={[
                  'rounded-sm px-3 py-2 text-xs font-black transition',
                  embedMode === 'playlist' ? 'bg-primary text-black' : 'text-white/64 hover:text-white',
                ].join(' ')}
              >
                With playlist
              </button>
            </div>
          ) : null}
          <div className="mb-2 flex items-center justify-between gap-3">
            <div className="inline-flex min-w-0 items-center gap-2 text-sm font-black text-white">
              <Code2 className="h-4 w-4 shrink-0 text-primary" />
              {embedMode === 'playlist' && playlistEmbedCode ? 'Embed with playlist' : 'Embed video only'}
            </div>
            <button
              type="button"
              onClick={() => {
                if (embedMode === 'playlist' && playlistEmbedCode) {
                  onCopyPlaylistEmbed()
                } else {
                  onCopyEmbed()
                }
              }}
              className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-md bg-white px-3 text-xs font-black text-black transition hover:bg-white/86"
            >
              {selectedEmbedCopied ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
              {selectedEmbedCopied ? 'Copied' : 'Copy'}
            </button>
          </div>
          <textarea
            value={selectedEmbedCode}
            readOnly
            aria-label="Embed code"
            className="h-24 w-full resize-none rounded-md border border-white/10 bg-black/55 p-2 font-mono text-[11px] leading-4 text-white/70 outline-none focus:border-primary/50"
            onFocus={(event) => event.currentTarget.select()}
          />
        </div>
      </div>
    </div>
  )
}

function FacebookIcon({ className }: ShareIconProps) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={className} fill="currentColor">
      <path d="M14.2 8.1V6.6c0-.7.5-.9.9-.9h2.2V2.2L14.2 2c-3.4 0-4.2 2.1-4.2 4.1v2H7.3v3.9H10V22h4.2v-10h3.1l.5-3.9h-3.6Z" />
    </svg>
  )
}

function XIcon({ className }: ShareIconProps) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={className} fill="currentColor">
      <path d="M13.8 10.5 21 2h-1.7l-6.2 7.3L8.1 2H2.3l7.6 11.1L2.3 22h1.7l6.7-7.8 5.3 7.8h5.8l-8-11.5Zm-2.4 2.8-.8-1.1L4.5 3.3h2.8l4.9 7 .8 1.1 6.4 9.2h-2.8l-5.2-7.3Z" />
    </svg>
  )
}

function WhatsAppIcon({ className }: ShareIconProps) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={className} fill="currentColor">
      <path d="M12 2.2A9.7 9.7 0 0 0 3.7 17L2.5 21.8l4.9-1.3A9.7 9.7 0 1 0 12 2.2Zm0 17.5c-1.6 0-3.1-.5-4.4-1.3l-.3-.2-2.9.8.8-2.8-.2-.3a7.8 7.8 0 1 1 7 3.8Zm4.3-5.8c-.2-.1-1.4-.7-1.6-.8-.2-.1-.4-.1-.6.1l-.7.9c-.1.2-.3.2-.5.1a6.4 6.4 0 0 1-1.9-1.2 7.4 7.4 0 0 1-1.3-1.7c-.1-.2 0-.4.1-.5l.4-.5c.1-.1.1-.2.2-.4.1-.1 0-.3 0-.4l-.7-1.6c-.2-.4-.4-.4-.6-.4h-.5c-.2 0-.4.1-.6.3-.2.2-.8.8-.8 2s.8 2.3.9 2.4c.1.2 1.7 2.7 4.2 3.7.6.3 1 .4 1.4.5.6.2 1.1.1 1.5.1.5-.1 1.4-.6 1.6-1.1.2-.6.2-1 .1-1.1 0-.2-.2-.3-.4-.4Z" />
    </svg>
  )
}

function LinkedInIcon({ className }: ShareIconProps) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={className} fill="currentColor">
      <path d="M5.3 8.9H2.1V22h3.2V8.9ZM3.7 2.5a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 0 0 0-3.8Zm18.2 12.2V22h-3.2v-6.8c0-1.7-.6-2.8-2.1-2.8-1.2 0-1.8.8-2.1 1.5-.1.3-.1.7-.1 1V22h-3.2s.1-11.5 0-12.7h3.2v1.8c.4-.7 1.2-1.6 3-1.6 2.2 0 4.5 1.4 4.5 5.2Z" />
    </svg>
  )
}

function VideoDetailSkeleton() {
  return (
    <>
      <section className="relative left-1/2 w-screen -translate-x-1/2 bg-black">
        <div className="w-screen">
          <div className="relative aspect-video h-auto min-h-0 w-full overflow-hidden bg-[#070707] sm:aspect-auto sm:h-[80svh] sm:min-h-[420px]">
            <div className="absolute inset-0 animate-pulse bg-[radial-gradient(circle_at_50%_42%,rgba(255,255,255,0.10),transparent_30%),linear-gradient(110deg,rgba(255,255,255,0.035)_0%,rgba(255,255,255,0.075)_26%,rgba(255,255,255,0.035)_52%)]" />
            <div className="absolute left-1/2 top-1/2 h-16 w-16 -translate-x-1/2 -translate-y-1/2 animate-pulse rounded-full bg-white/14" />
            <div className="absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-black/80 to-transparent" />
            <div className="absolute bottom-5 left-4 right-4 h-2 animate-pulse rounded-full bg-white/12 sm:left-8 sm:right-8" />
          </div>
          <div className="border-t border-white/10 bg-[#050505] px-3 pb-4 pt-4 sm:px-6 lg:px-8">
            <div className="flex w-full flex-col gap-4 md:flex-row md:items-center md:justify-between">
              <div className="min-w-0 flex-1">
                <div className="h-7 w-11/12 max-w-5xl animate-pulse rounded-md bg-white/12 sm:h-8" />
                <div className="mt-3 flex items-center gap-3">
                  <div className="h-12 w-12 animate-pulse rounded-full bg-white/12" />
                  <div className="min-w-0 flex-1">
                    <div className="h-4 w-48 animate-pulse rounded bg-white/12" />
                    <div className="mt-2 h-3 w-32 animate-pulse rounded bg-white/8" />
                  </div>
                </div>
              </div>
              <div className="hidden items-center gap-4 md:flex">
                <div className="h-4 w-20 animate-pulse rounded bg-white/10" />
                <div className="h-4 w-16 animate-pulse rounded bg-white/10" />
              </div>
            </div>
          </div>
        </div>
      </section>

      <section className="px-3 pb-8 pt-3 sm:px-6 lg:px-8">
        <div className="w-full">
          <div className="flex flex-wrap gap-2">
            <div className="h-6 w-20 animate-pulse rounded-sm bg-white/10" />
            <div className="h-6 w-24 animate-pulse rounded-sm bg-white/8" />
          </div>
          <div className="mt-3 flex flex-wrap gap-4">
            <div className="h-4 w-24 animate-pulse rounded bg-white/10" />
            <div className="h-4 w-20 animate-pulse rounded bg-white/10" />
            <div className="h-4 w-16 animate-pulse rounded bg-white/10" />
          </div>
          <div className="mt-4 h-24 animate-pulse rounded-md bg-white/[0.055]" />
          <div className="mt-8 h-7 w-64 animate-pulse rounded-md bg-white/10" />
          <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-6">
            {Array.from({ length: 6 }).map((_, index) => (
              <div key={index} className="grid gap-2">
                <div className="aspect-video animate-pulse rounded-md bg-white/[0.07]" />
                <div className="h-4 animate-pulse rounded bg-white/10" />
                <div className="h-3 w-2/3 animate-pulse rounded bg-white/7" />
              </div>
            ))}
          </div>
        </div>
      </section>
    </>
  )
}

function getSlugFromPath() {
  const match = window.location.pathname.match(/^\/video-details\/([^/]+)/)
  return match?.[1] ? decodeURIComponent(match[1]) : ''
}

function getEmbedSlugFromPath() {
  const match = window.location.pathname.match(/^\/video-embed\/([^/]+)/)
  return match?.[1] ? decodeURIComponent(match[1]) : ''
}

function getQueryValue(key: string) {
  return new URLSearchParams(window.location.search).get(key)
}

function resolvePlayerUrl(video: VideoDetail) {
  const mappedSources = Array.isArray(video.video_links)
    ? video.video_links
      .filter((item) => item.url_type !== 'Embedded')
      .map((item) => item.url ?? item.server_url)
    : []
  const sources = [video.video_url_input, ...mappedSources, video.trailer_url]
    .filter((source): source is string => Boolean(source))

  return sources
    .map((source, index) => ({ source, index, score: mobilePlaybackScore(source) }))
    .sort((left, right) => right.score - left.score || left.index - right.index)[0]?.source ?? null
}

function mobilePlaybackScore(source: string) {
  const path = source.split(/[?#]/)[0].toLowerCase()

  if (path.endsWith('.mp4') || path.endsWith('.m4v')) return 5
  if (path.endsWith('.m3u8')) return 4
  if (!/\.[a-z0-9]{2,5}$/.test(path)) return 3
  if (path.endsWith('.webm')) return 2
  if (path.endsWith('.mov')) return 1

  return 0
}

function hasVideoAccess(video: VideoDetail) {
  if (video.access === 'free') return true
  if (video.access === 'pay-per-view') return Boolean(video.is_purchased)
  if (video.access !== 'paid') return true

  if (typeof video.has_content_access !== 'undefined' && video.has_content_access !== null) {
    return Boolean(video.has_content_access)
  }

  return Boolean(isAuthenticated() && window.ezwayAuth?.is_subscribe)
}

function isAuthenticated() {
  return window.isAuthenticated === true && Boolean(window.ezwayAuth)
}

function requiredPlanLabel(video: VideoDetail) {
  if (video.required_plan_name) return video.required_plan_name
  if (video.required_plan_level || video.plan_level) return `Plan Level ${video.required_plan_level ?? video.plan_level}`

  return 'a premium plan'
}

function formatCompactCount(value: number) {
  const count = Math.max(0, Number(value) || 0)

  if (count >= 1_000_000) {
    return `${Number((count / 1_000_000).toFixed(1)).toLocaleString()}M`
  }

  if (count >= 1_000) {
    return `${Number((count / 1_000).toFixed(1)).toLocaleString()}K`
  }

  return count.toLocaleString()
}

function buildVideoHref(video: MediaItem, channelId?: string | number | null) {
  if (!video.slug) return '/videos'

  const params = new URLSearchParams({ autoplay: '1' })
  if (video.ondemand_channel_id ?? channelId) {
    params.set('ondemand_channel', String(video.ondemand_channel_id ?? channelId))
  }

  return `/video-details/${video.slug}?${params.toString()}`
}

function buildPlaylistWatchUrl(video: MediaItem, channelId?: string | number | null, playlistId?: string | null) {
  if (!video.slug) return '/videos'

  const params = new URLSearchParams({ autoplay: '1' })
  if (video.ondemand_channel_id ?? channelId) {
    params.set('ondemand_channel', String(video.ondemand_channel_id ?? channelId))
  }
  if (playlistId) {
    params.set('playlist', playlistId)
  }

  return `/video-details/${video.slug}?${params.toString()}`
}

function previewHref(video: MediaItem) {
  return video.video_url_input ?? video.video_url ?? video.trailer_url ?? null
}

function resolvePreviewImage(item: MediaItem) {
  return item.poster_image
    ?? item.poster_tv_image
    ?? item.thumbnail_url
    ?? item.poster_url
    ?? item.cover_image_url
    ?? item.details?.thumbnail_image
    ?? null
}

function currentShareUrl() {
  return window.location.href
}

async function copyText(value: string) {
  if (navigator.clipboard?.writeText) {
    await navigator.clipboard.writeText(value)
    return
  }

  const input = document.createElement('input')
  input.value = value
  input.setAttribute('readonly', '')
  input.style.position = 'fixed'
  input.style.opacity = '0'
  document.body.appendChild(input)
  input.select()
  document.execCommand('copy')
  document.body.removeChild(input)
}

function buildEmbedCode(video: VideoDetail, ondemandChannel?: string | null, playlistId?: string | null) {
  const src = buildEmbedUrl(video, ondemandChannel, playlistId)

  if (playlistId) {
    return `<div style="position:relative;width:100%;max-width:1600px;height:clamp(520px,70vw,900px);background:#000;overflow:hidden;"><iframe src="${escapeHtmlAttribute(src)}" title="eZWay TV playlist player" style="position:absolute;inset:0;width:100%;height:100%;border:0;" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>`
  }

  return `<div style="position:relative;width:100%;max-width:1200px;aspect-ratio:16/9;background:#000;overflow:hidden;"><iframe src="${escapeHtmlAttribute(src)}" title="eZWay TV video player" style="position:absolute;inset:0;width:100%;height:100%;border:0;" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>`
}

function buildEmbedUrl(video: VideoDetail, ondemandChannel?: string | null, playlistId?: string | null) {
  const slug = video.slug ?? String(video.id)
  const url = new URL(`/video-embed/${encodeURIComponent(slug)}`, window.location.origin)

  if (ondemandChannel) {
    url.searchParams.set('ondemand_channel', ondemandChannel)
  }
  if (playlistId) {
    url.searchParams.set('playlist', playlistId)
  }

  return url.toString()
}

function buildPlaylistEmbedUrl(video: MediaItem, channelId?: string | number | null, playlistId?: string | null, autoplay = false) {
  if (!video.slug) return '#'

  const params = new URLSearchParams()
  if (video.ondemand_channel_id ?? channelId) {
    params.set('ondemand_channel', String(video.ondemand_channel_id ?? channelId))
  }
  if (playlistId) {
    params.set('playlist', playlistId)
  }
  if (autoplay) {
    params.set('autoplay', '1')
  }

  return `/video-embed/${encodeURIComponent(video.slug)}?${params.toString()}`
}

function buildWatchUrl(video: VideoDetail, ondemandChannel?: string | null) {
  const slug = video.slug ?? String(video.id)
  const url = new URL(`/video-details/${encodeURIComponent(slug)}`, window.location.origin)

  url.searchParams.set('autoplay', '1')
  if (ondemandChannel) {
    url.searchParams.set('ondemand_channel', ondemandChannel)
  }

  return url.toString()
}

function escapeHtmlAttribute(value: string) {
  return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;')
}

function cleanDisplayText(value?: string | null, fallback = '') {
  const text = stripHtml(value ?? '')

  return text || fallback
}

function stripHtml(value: string) {
  return decodeHtmlEntities(value.replace(/<[^>]*>/g, ' ')).replace(/\s+/g, ' ').trim()
}

function decodeHtmlEntities(value: string) {
  if (!value) return ''

  if (typeof document !== 'undefined') {
    const textarea = document.createElement('textarea')
    textarea.innerHTML = value
    return textarea.value
  }

  return value
    .replace(/&amp;/gi, '&')
    .replace(/&quot;/gi, '"')
    .replace(/&#039;|&apos;/gi, "'")
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
}
