import {AdviceArticle} from "@/components/discovery/advice-library";
export default function Page({params}:{params:{slug:string}}){return <AdviceArticle slug={params.slug}/>;}
