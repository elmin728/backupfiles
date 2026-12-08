import sympy as sp

x = sp.Symbol('x')
function = 3*x**2

# --- Indefinite Integral ---
indefinite_integral = sp.integrate(function, x)
print("Indefinite integral:", indefinite_integral)
# Output: x**3

# --- Definite Integral (from x=1 to x=3) ---
# Syntax: (variable, lower_limit, upper_limit)
definite_integral = sp.integrate(function, (x, 1, 3))
print("Definite integral result:", definite_integral)
# Output: 26