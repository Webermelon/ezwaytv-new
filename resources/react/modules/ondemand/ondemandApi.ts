import { api } from '@/lib/api'
import type { ApiEnvelope, MediaItem, PaginatedData } from '@/modules/home/types'

export async function loadOnDemandChannels() {
  const response = await api.get<ApiEnvelope<PaginatedData<MediaItem>>>('/api/v3/ondemand?per_page=50')

  return response.data?.data ?? []
}

export async function loadOnDemandProfile(username: string) {
  const [profile, videos] = await Promise.all([
    api.get<ApiEnvelope<MediaItem>>(`/api/v3/ondemand/${encodeURIComponent(username)}`),
    api.get<ApiEnvelope<PaginatedData<MediaItem>>>(`/api/v3/ondemand/${encodeURIComponent(username)}/videos?per_page=50`),
  ])

  return {
    profile: profile.data ?? null,
    videos: videos.data?.data ?? [],
    movies: profile.data?.movies ?? [],
    playlists: profile.data?.playlists ?? [],
  }
}

export type ChannelRatingSummary = {
  channel_id?: number | string
  average: number | null
  count: number
  user_rating: number | null
  can_rate: boolean
  is_owner: boolean
}

function ratingPath(username: string) {
  return `/on-demand/${encodeURIComponent(username)}/rating`
}

export async function loadChannelRating(username: string) {
  const response = await api.get<ApiEnvelope<ChannelRatingSummary>>(ratingPath(username))

  return response.data ?? null
}

export async function saveChannelRating(username: string, rating: number) {
  const response = await api.post<ApiEnvelope<ChannelRatingSummary>>(ratingPath(username), { rating })

  return response.data ?? null
}

export async function removeChannelRating(username: string) {
  const response = await api.delete<ApiEnvelope<ChannelRatingSummary>>(ratingPath(username))

  return response.data ?? null
}
