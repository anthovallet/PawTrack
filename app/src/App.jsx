import { Routes, Route } from 'react-router-dom'
import Layout from '@/layout/Layout'
import ProtectedRoute from '@/layout/ProtectedRoute'
import GuestRoute from '@/layout/GuestRoute'
import Home from '@/pages/Home'
import Register from '@/pages/Register'
import Login from '@/pages/Login'
import Dashboard from '@/pages/Dashboard'
import AnimalDetail from '@/pages/AnimalDetail'
import NewAnimal from '@/pages/NewAnimal'

/**
 * Table de routage de l'application.
 */
function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        {/* Réservées aux visiteurs : un utilisateur connecté va au dashboard. */}
        <Route element={<GuestRoute />}>
          <Route path="/" element={<Home />} />
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
        </Route>

        <Route element={<ProtectedRoute />}>
          <Route path="/dashboard" element={<Dashboard />} />
          <Route path="/animals/new" element={<NewAnimal />} />
          <Route path="/animals/:id" element={<AnimalDetail />} />
        </Route>
      </Route>
    </Routes>
  )
}

export default App
