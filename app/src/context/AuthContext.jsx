import { createContext, useContext, useState, useEffect } from 'react'
import { apiGet, apiPost } from '@/api'

const AuthContext = createContext(null)

/**
 * Expose l'état d'authentification à toute l'application.
 *
 * Le JWT étant stocké dans un cookie httpOnly, il est invisible au JS : l'état
 * de connexion ne peut être déterminé qu'en interrogeant le back au démarrage.
 */
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    apiGet('/api/me')
      .then((data) => setUser(data))
      .catch(() => setUser(null)) // 401 ou back injoignable
      .finally(() => setLoading(false))
  }, [])

  /**
   * Le cookie d'abord, l'état ensuite : si l'appel échoue, l'exception remonte
   * et `user` reste en place, car l'utilisateur est toujours connecté.
   */
  async function logout() {
    await apiPost('/api/auth/logout')
    setUser(null)
  }

  return (
    <AuthContext.Provider value={{ user, setUser, loading, logout }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  return useContext(AuthContext)
}
