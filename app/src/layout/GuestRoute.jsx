import { Navigate, Outlet } from 'react-router-dom'
import { useAuth } from '@/context/AuthContext'

/**
 * Pendant de ProtectedRoute : réserve ses routes enfants aux visiteurs. Un
 * utilisateur connecté qui ouvre l'accueil, /login ou /register arrive sur son
 * tableau de bord.
 */
function GuestRoute() {
  const { user, loading } = useAuth()

  if (loading) {
    return <p>Chargement…</p>
  }

  if (user) {
    return <Navigate to="/dashboard" replace />
  }

  return <Outlet />
}

export default GuestRoute
