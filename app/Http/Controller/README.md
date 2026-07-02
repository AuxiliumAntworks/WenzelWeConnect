# Controller

Neue fachliche Einstiegspunkte werden hier angelegt statt als weitere grosse
`if ($path === ...)`-Bloecke in `public/index.php`.

Bis Phase 3 einen Router bereitstellt, koennen bestehende Routen noch im
Monolithen delegieren. Die neue Fachlogik soll trotzdem in Controller, Services
und Views liegen.
