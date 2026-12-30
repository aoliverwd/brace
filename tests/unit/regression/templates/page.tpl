[@include header]
<main>
	<p>{{ title|upper }}</p>
	{{ if items }}
	<ul>
		{{ each items as item }}
		<li>{{ item->name }} [tag v="{{ item->id }}"]</li>
		{{ end }}
	</ul>
	{{ else }}
	<p>None</p>
	{{ end }}
</main>
<script>
  let a = [1, 2]; // {{ title }}
</script>
<!-- gone -->
<footer>end</footer>
